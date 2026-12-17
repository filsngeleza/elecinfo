<?php

namespace App\Services;

use App\Filament\Resources\IncidentResource;
use App\Models\Incident;
use App\Models\PriceItem;
use App\Models\ProjectExpense;
use App\Models\Sequence;
use App\Models\TechSyncOp;
use App\Models\Ticket;
use App\Models\TicketMaterial;
use App\Models\TicketTimeEntry;
use App\Models\User;
use App\Notifications\StaffAlert;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Portail technicien (M13) : chaque saisie du terrain (en ligne ou rejouée après une coupure de réseau)
 * passe par apply(), qui vérifie l'affectation, refuse toute modification après signature du client
 * et ignore une saisie déjà reçue (même identifiant) pour éviter les doublons.
 */
class TechnicianService
{
    /** Statuts que le technicien peut donner lui-même (la clôture reste au back-office). */
    public const TECH_STATUSES = ['en_route', 'in_progress', 'on_hold', 'resolved'];

    public const PHOTO_MAX_BYTES = 512000; // 500 Ko

    public function __construct(private TicketService $tickets, private AttachmentStore $files) {}

    /** Interventions affectées au technicien, ouvertes ou du jour. */
    public function missions(User $tech)
    {
        return Ticket::query()->whereHas('technicians', fn ($q) => $q->whereKey($tech->id))
            ->where(fn ($q) => $q->whereNotIn('status', ['closed', 'cancelled'])->orWhereDate('updated_at', today()))
            ->with(['client', 'site', 'project'])->orderByRaw('scheduled_at is null')->orderBy('scheduled_at')->get();
    }

    public function assertAssigned(User $tech, Ticket $ticket): void
    {
        if (! $ticket->technicians()->whereKey($tech->id)->exists()) {
            throw ValidationException::withMessages(['ticket' => __('Cette intervention ne vous est pas affectée.')]);
        }
    }

    private function assertEditable(Ticket $ticket): void
    {
        if ($ticket->isSigned()) {
            throw ValidationException::withMessages(['ticket' => __('Intervention signée par le client : elle ne peut plus être modifiée.')]);
        }
        if (in_array($ticket->status, ['closed', 'cancelled'], true)) {
            throw ValidationException::withMessages(['ticket' => __('Intervention clôturée.')]);
        }
    }

    /**
     * Applique une saisie. Idempotent : une saisie déjà reçue renvoie son résultat d'origine sans rien refaire.
     *
     * @return array{uuid: string, result: string, message: ?string, duplicate?: bool}
     */
    public function apply(User $tech, array $op): array
    {
        $uuid = (string) ($op['uuid'] ?? '');
        if (! Str::isUuid($uuid)) {
            return ['uuid' => $uuid, 'result' => 'rejected', 'message' => __('Identifiant de saisie invalide.')];
        }
        if ($done = TechSyncOp::query()->find($uuid)) {
            return ['uuid' => $uuid, 'result' => $done->result, 'message' => $done->message, 'duplicate' => true];
        }

        try {
            DB::transaction(function () use ($tech, $op, $uuid) {
                $this->dispatch($tech, $op);
                TechSyncOp::query()->create(['uuid' => $uuid, 'user_id' => $tech->id, 'type' => (string) $op['type'], 'result' => 'ok']);
            });

            return ['uuid' => $uuid, 'result' => 'ok', 'message' => null];
        } catch (ValidationException $e) {
            $msg = mb_substr((string) collect($e->errors())->flatten()->first(), 0, 250);
            TechSyncOp::query()->create(['uuid' => $uuid, 'user_id' => $tech->id, 'type' => (string) ($op['type'] ?? '?'), 'result' => 'rejected', 'message' => $msg]);

            return ['uuid' => $uuid, 'result' => 'rejected', 'message' => $msg];
        }
    }

    private function dispatch(User $tech, array $op): void
    {
        $type = (string) ($op['type'] ?? '');
        $data = (array) ($op['data'] ?? []);
        $at = $this->clientTime($op['at'] ?? null);

        if ($type === 'incident') {
            $ticket = isset($data['ticket_id']) ? Ticket::query()->find($data['ticket_id']) : null;
            if ($ticket) {
                $this->assertAssigned($tech, $ticket);
            }
            $this->reportIncident($tech, $ticket, (string) ($data['type'] ?? ''), (string) ($data['severity'] ?? 'medium'), (string) ($data['description'] ?? ''), $at);

            return;
        }

        $ticket = Ticket::query()->find($data['ticket_id'] ?? 0);
        if (! $ticket) {
            throw ValidationException::withMessages(['ticket' => __('Intervention introuvable.')]);
        }
        $this->assertAssigned($tech, $ticket);
        $this->assertEditable($ticket);

        match ($type) {
            'status' => $this->setStatus($tech, $ticket, (string) ($data['status'] ?? ''), $data['note'] ?? null),
            'note' => $ticket->events()->create(['user_id' => $tech->id, 'note' => $this->text($data['note'] ?? '', 2000), 'visible_to_client' => false]),
            'report' => $ticket->update(['report_notes' => $this->text($data['report'] ?? '', 10000)]),
            'clock_in' => $this->clockIn($tech, $ticket, $at),
            'clock_out' => $this->clockOut($tech, $ticket, $at),
            'material' => $this->declareMaterial($tech, $ticket, $data),
            'photo' => $this->storePhotoData($tech, $ticket, (string) ($data['image'] ?? '')),
            'sign' => $this->sign($tech, $ticket, (string) ($data['name'] ?? ''), (string) ($data['signature'] ?? '')),
            default => throw ValidationException::withMessages(['type' => __('Type de saisie inconnu.')]),
        };
    }

    /** Heure de la saisie sur l'appareil, bornée (pas dans le futur, pas plus de 7 jours en arrière). */
    private function clientTime(mixed $at): Carbon
    {
        try {
            $t = $at ? Carbon::parse($at) : now();
        } catch (Throwable) {
            $t = now();
        }

        return $t->isFuture() ? now() : ($t->lt(now()->subDays(7)) ? now() : $t);
    }

    private function text(mixed $v, int $max): string
    {
        $v = trim((string) $v);
        if ($v === '') {
            throw ValidationException::withMessages(['text' => __('Le texte est vide.')]);
        }

        return mb_substr($v, 0, $max);
    }

    public function setStatus(User $tech, Ticket $ticket, string $status, ?string $note): void
    {
        if (! in_array($status, self::TECH_STATUSES, true)) {
            throw ValidationException::withMessages(['status' => __('Statut non autorisé depuis le portail technicien.')]);
        }
        $this->tickets->transition($ticket, $status, $tech, $note ? mb_substr($note, 0, 2000) : null);
    }

    public function clockIn(User $tech, Ticket $ticket, Carbon $at): TicketTimeEntry
    {
        if (TicketTimeEntry::query()->where('user_id', $tech->id)->whereNull('ended_at')->exists()) {
            throw ValidationException::withMessages(['time' => __('Un pointage est déjà en cours : terminez-le d\'abord.')]);
        }

        return $ticket->timeEntries()->create(['user_id' => $tech->id, 'started_at' => $at]);
    }

    /** Fin de pointage : durée et coût (coût horaire des Paramètres) ; si l'intervention relève d'un projet, la dépense « heures » y est ajoutée. */
    public function clockOut(User $tech, Ticket $ticket, Carbon $at): TicketTimeEntry
    {
        $entry = $ticket->timeEntries()->where('user_id', $tech->id)->whereNull('ended_at')->latest('started_at')->first();
        if (! $entry) {
            throw ValidationException::withMessages(['time' => __('Aucun pointage en cours sur cette intervention.')]);
        }
        $end = $at->lt($entry->started_at) ? $entry->started_at->copy() : $at;
        $minutes = (int) max(1, round($entry->started_at->diffInMinutes($end)));
        $rate = settings('technician_hourly_cost');
        $cost = is_numeric($rate) && (float) $rate > 0 ? round($minutes / 60 * (float) $rate, 2) : null;
        $entry->fill(['ended_at' => $end, 'minutes' => $minutes, 'cost' => $cost]);
        if ($cost !== null && $ticket->project_id && ! $ticket->project?->isClosed()) {
            $expense = ProjectExpense::query()->create([
                'project_id' => $ticket->project_id, 'nature' => 'main_oeuvre', 'source' => 'heures',
                'label' => __('Heures :name, intervention :ref', ['name' => $tech->name, 'ref' => $ticket->reference]),
                'amount' => $cost, 'spent_on' => $end->toDateString(), 'user_id' => $tech->id,
            ]);
            $entry->project_expense_id = $expense->id;
        }
        $entry->save();

        return $entry;
    }

    public function declareMaterial(User $tech, Ticket $ticket, array $data): TicketMaterial
    {
        $qty = (float) ($data['quantity'] ?? 0);
        if ($qty <= 0 || $qty > 100000) {
            throw ValidationException::withMessages(['quantity' => __('Quantité invalide.')]);
        }
        $item = isset($data['price_item_id']) ? PriceItem::query()->where('is_active', true)->find($data['price_item_id']) : null;

        return $ticket->usedMaterials()->create([
            'price_item_id' => $item?->id,
            'description' => $item?->name ?? $this->text($data['description'] ?? '', 190),
            'quantity' => $qty, 'unit' => $item?->unit ?? mb_substr((string) ($data['unit'] ?? 'u'), 0, 20),
            'declared_by' => $tech->id, 'status' => 'declared',
        ]);
    }

    /** Validation par un responsable ; la sortie de stock correspondante est faite par le module Stocks. */
    public function validateMaterial(TicketMaterial $m, User $by, bool $accept = true): void
    {
        if ($m->status !== 'declared') {
            throw ValidationException::withMessages(['status' => __('Ce matériel a déjà été traité.')]);
        }
        $m->update(['status' => $accept ? 'validated' : 'rejected', 'validated_by' => $by->id, 'validated_at' => now()]);
        Audit::log($accept ? 'ticket.material_validated' : 'ticket.material_rejected', $m, ['qty' => (float) $m->quantity], $by->id);
        event('ticket.material_validated', [$m]);
    }

    /** Un incident de sécurité notifie immédiatement les responsables techniques. */
    public function reportIncident(User $tech, ?Ticket $ticket, string $type, string $severity, string $description, ?Carbon $at = null): Incident
    {
        if (! array_key_exists($type, Incident::TYPES)) {
            throw ValidationException::withMessages(['type' => __('Type d\'incident inconnu.')]);
        }
        $incident = Incident::query()->create([
            'reference' => Sequence::next('incident', 'INC'), 'type' => $type,
            'severity' => array_key_exists($severity, Incident::SEVERITIES) ? $severity : 'medium',
            'ticket_id' => $ticket?->id, 'reported_by' => $tech->id,
            'description' => $this->text($description, 5000), 'occurred_at' => $at ?? now(),
        ]);
        Audit::log('incident.reported', $incident, ['type' => $type], $tech->id);
        if ($type === 'safety') {
            $title = __('Incident de sécurité :ref', ['ref' => $incident->reference]);
            $body = $tech->name.($ticket ? ' · '.$ticket->reference : '').' : '.Str::limit($incident->description, 200);
            foreach (User::role('responsable_technique')->where('is_active', true)->get() as $manager) {
                try {
                    $manager->notify(new StaffAlert($title, $body, IncidentResource::getUrl('view', ['record' => $incident], panel: 'admin')));
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }

        return $incident;
    }

    /** Photo envoyée par le portail (déjà compressée sur l'appareil) : 500 Ko au plus, image JPEG, PNG ou WebP. */
    public function storePhoto(User $tech, Ticket $ticket, UploadedFile $file): void
    {
        if ($file->getSize() > self::PHOTO_MAX_BYTES) {
            throw ValidationException::withMessages(['photo' => __('La photo dépasse 500 Ko après compression.')]);
        }
        $this->files->inspect($file, ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'], 500);
        $this->files->store($file, $ticket, $tech->id);
    }

    private function storePhotoData(User $tech, Ticket $ticket, string $dataUrl): void
    {
        $file = $this->fileFromDataUrl($dataUrl, 'photo');
        try {
            $this->storePhoto($tech, $ticket, $file);
        } finally {
            @unlink($file->getPathname());
        }
    }

    private function fileFromDataUrl(string $dataUrl, string $name): UploadedFile
    {
        if (! preg_match('#^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m)) {
            throw ValidationException::withMessages(['image' => __('Image invalide.')]);
        }
        $bin = base64_decode($m[2], true);
        if ($bin === false || strlen($bin) > self::PHOTO_MAX_BYTES) {
            throw ValidationException::withMessages(['image' => __('La photo dépasse 500 Ko après compression.')]);
        }
        $tmp = tempnam(sys_get_temp_dir(), 'ei');
        file_put_contents($tmp, $bin);

        return new UploadedFile($tmp, $name.'.'.($m[1] === 'jpeg' ? 'jpg' : $m[1]), 'image/'.$m[1], null, true);
    }

    /** Signature du client : l'intervention passe à « Résolu » et devient non modifiable par le technicien. */
    public function sign(User $tech, Ticket $ticket, string $name, string $signatureDataUrl): void
    {
        $name = trim($name);
        if ($name === '') {
            throw ValidationException::withMessages(['name' => __('Indiquez le nom du signataire.')]);
        }
        if (blank($ticket->report_notes) && blank($ticket->resolution)) {
            throw ValidationException::withMessages(['report' => __('Saisissez le rapport d\'intervention avant la signature.')]);
        }
        if (! preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $signatureDataUrl, $m) || strlen($m[1]) > 400000) {
            throw ValidationException::withMessages(['signature' => __('Signature invalide.')]);
        }
        $bin = base64_decode($m[1], true);
        if ($bin === false || ! str_starts_with($bin, "\x89PNG")) {
            throw ValidationException::withMessages(['signature' => __('Signature invalide.')]);
        }
        $path = 'private/signatures/'.now()->format('Y/m').'/'.Str::uuid().'.png';
        Storage::disk('local')->put($path, $bin);
        if ($ticket->status !== 'resolved') {
            if (! $ticket->canTransitionTo('resolved')) {
                $this->tickets->transition($ticket, 'in_progress', $tech, null, false);
            }
            $ticket->resolution = $ticket->resolution ?: $ticket->report_notes;
            $this->tickets->transition($ticket, 'resolved', $tech, __('Intervention signée par :name.', ['name' => $name]));
        }
        $ticket->forceFill(['signed_at' => now(), 'signed_by_name' => mb_substr($name, 0, 190), 'signature_path' => $path])->save();
        Audit::log('ticket.signed', $ticket, ['by' => $name], $tech->id);
    }
}
