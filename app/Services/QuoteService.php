<?php

namespace App\Services;

use App\Models\Quote;
use App\Models\Sequence;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\QuoteSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Cycle de vie des devis (M03) : brouillon → (validation) → envoi → acceptation / refus → transformation.
 * - Numérotation continue attribuée à l'émission (DEV-AAAA-NNNN).
 * - Validation obligatoire au-delà d'un seuil de montant ou de remise, par une autre personne que l'auteur.
 * - Toute modification d'un devis envoyé passe par une nouvelle version ; l'ancienne reste consultable.
 */
class QuoteService
{
    public function recalculate(Quote $quote): Quote
    {
        $quote->load('items');
        $gross = 0.0;
        $net = 0.0;
        foreach ($quote->items as $item) {
            $lineGross = (float) $item->quantity * (float) $item->unit_price;
            $gross += $lineGross;
            $net += (float) $item->line_total;
        }
        $tax = round($net * (float) $quote->tax_rate / 100, 2);
        $quote->forceFill([
            'subtotal' => round($net, 2),
            'discount_total' => round($gross - $net, 2),
            'tax_total' => $tax,
            'total' => round($net + $tax, 2),
        ])->saveQuietly();

        return $quote;
    }

    public function needsApproval(Quote $quote): bool
    {
        $threshold = (float) settings('quote_approval_threshold', 5000);
        $maxDiscount = (float) settings('quote_max_discount_without_approval', 10);

        return (float) $quote->subtotal > $threshold || $quote->maxDiscountPct() > $maxDiscount;
    }

    public function submitForApproval(Quote $quote, User $by): Quote
    {
        $this->assertStatus($quote, ['draft']);
        $this->recalculate($quote);
        if (! $quote->items()->exists()) {
            throw ValidationException::withMessages(['items' => 'Le devis ne contient aucune ligne.']);
        }
        if ($free = $quote->items->first(fn ($i) => (float) $i->unit_price <= 0)) {
            throw ValidationException::withMessages(['items' => 'La ligne « '.$free->description.' » n\'a pas de prix.']);
        }
        $quote->update(['status' => $this->needsApproval($quote) ? 'pending_approval' : 'approved']);
        Audit::log('quote.submitted', $quote, ['status' => $quote->status, 'total' => $quote->total], $by->id);

        return $quote;
    }

    public function approve(Quote $quote, User $approver): Quote
    {
        $this->assertStatus($quote, ['pending_approval']);
        if (! $approver->can('quotes.approve')) {
            throw ValidationException::withMessages(['status' => 'Vous n\'avez pas le droit de valider un devis.']);
        }
        // Séparation des responsabilités (M20) : l'auteur ne valide pas son propre devis.
        if ($quote->created_by === $approver->id) {
            throw ValidationException::withMessages(['status' => 'L\'auteur d\'un devis ne peut pas le valider lui-même.']);
        }
        $quote->update(['status' => 'approved', 'approved_by' => $approver->id, 'approved_at' => now()]);
        Audit::log('quote.approved', $quote, ['total' => $quote->total], $approver->id);

        return $quote;
    }

    /** Émet le devis : numéro définitif, lien sécurisé, envoi au client. Retourne le lien en clair (non stocké). */
    public function send(Quote $quote, User $by): string
    {
        $this->assertStatus($quote, ['approved']);
        $token = Str::random(48);

        DB::transaction(function () use ($quote, $token) {
            $number = $quote->number ?? $this->numberFor($quote);
            $quote->update([
                'number' => $number,
                'status' => 'sent',
                'sent_at' => now(),
                'valid_until' => $quote->valid_until ?? now()->addDays((int) settings('quote_validity_days', 30)),
                'public_token_hash' => hash('sha256', $token),
            ]);
            $quote->quoteRequest?->update(['status' => 'quoted']);
            $quote->opportunity?->update(['stage' => 'proposal', 'probability' => 50, 'amount' => $quote->total]);
        });

        $url = route(($quote->client->locale ?: 'fr').'.quotes.public', ['token' => $token]);
        $email = $quote->client->email ?: $quote->client->contacts()->where('is_primary', true)->value('email');
        if ($email) {
            Notification::route('mail', $email)->notify(new QuoteSent($quote, $url));
        }
        app(LeadService::class)->logInteraction($quote->client, 'Devis '.$quote->displayNumber().' envoyé', $email ? 'Envoyé à '.$email : 'Aucune adresse e-mail : lien à transmettre manuellement.', $quote, 'email', $by->id);
        Audit::log('quote.sent', $quote, ['number' => $quote->number, 'to' => $email], $by->id);

        return $url;
    }

    public function findByToken(string $token): ?Quote
    {
        return Quote::query()->where('public_token_hash', hash('sha256', $token))->first();
    }

    public function respond(Quote $quote, bool $accept, string $name, ?string $reason, ?string $ip): Quote
    {
        if ($quote->status !== 'sent') {
            throw ValidationException::withMessages(['decision' => __('Ce devis n\'attend plus de réponse.')]);
        }
        if ($quote->valid_until && $quote->valid_until->endOfDay()->isPast()) {
            $quote->update(['status' => 'expired']);
            throw ValidationException::withMessages(['decision' => __('Ce devis a expiré. Contactez-nous pour une mise à jour.')]);
        }

        $quote->update([
            'status' => $accept ? 'accepted' : 'refused',
            'responded_at' => now(),
            'response_ip' => $ip,
            'response_name' => $name,
            'refusal_reason' => $accept ? null : $reason,
        ]);
        $quote->quoteRequest?->update(['status' => $accept ? 'won' : 'lost']);
        $quote->opportunity?->update($accept ? ['stage' => 'won', 'probability' => 100] : ['stage' => 'lost', 'probability' => 0, 'lost_reason' => $reason]);
        if ($accept && $quote->client->status === 'prospect') {
            $quote->client->update(['status' => 'client']);
        }

        app(LeadService::class)->logInteraction($quote->client, 'Devis '.$quote->displayNumber().($accept ? ' accepté' : ' refusé').' en ligne', trim('Par '.$name.($reason ? ' — motif : '.$reason : '')), $quote);
        Audit::log($accept ? 'quote.accepted' : 'quote.refused', $quote, ['by' => $name, 'reason' => $reason]);
        app(LeadService::class)->alertStaff('quotes.manage', 'Devis '.$quote->displayNumber().($accept ? ' accepté' : ' refusé'), $quote->client->name.($reason ? ' : '.$reason : ''), url('/admin/quotes/'.$quote->id));

        return $quote;
    }

    /** Nouvelle version d'un devis déjà émis : copie des lignes, l'ancienne version est marquée « remplacée ». */
    public function newVersion(Quote $quote, User $by): Quote
    {
        if (! in_array($quote->status, ['sent', 'refused', 'expired'], true)) {
            throw ValidationException::withMessages(['status' => 'Seul un devis envoyé, refusé ou expiré peut faire l\'objet d\'une nouvelle version.']);
        }

        return DB::transaction(function () use ($quote, $by) {
            $latest = Quote::query()->where('group_uuid', $quote->group_uuid)->max('version');
            $copy = $quote->replicate(['number', 'status', 'approved_by', 'approved_at', 'sent_at', 'public_token_hash', 'responded_at', 'response_ip', 'response_name', 'refusal_reason', 'converted_to_type', 'converted_to_id', 'valid_until']);
            $copy->fill(['version' => $latest + 1, 'status' => 'draft', 'created_by' => $by->id]);
            $copy->number = $quote->number; // même numéro, version incrémentée
            $copy->save();
            foreach ($quote->items as $item) {
                $copy->items()->create($item->only(['price_item_id', 'description', 'quantity', 'unit', 'unit_price', 'discount_pct', 'position']));
            }
            if ($quote->status === 'sent') {
                $quote->update(['status' => 'superseded', 'public_token_hash' => null]);
            }
            $this->recalculate($copy);
            Audit::log('quote.new_version', $copy, ['from' => $quote->id, 'version' => $copy->version], $by->id);

            return $copy;
        });
    }

    /** Transforme un devis accepté en intervention, sans ressaisie (M03). */
    public function convertToTicket(Quote $quote, User $by): Ticket
    {
        $this->assertStatus($quote, ['accepted']);

        return DB::transaction(function () use ($quote, $by) {
            $ticket = app(TicketService::class)->create([
                'client_id' => $quote->client_id,
                'quote_id' => $quote->id,
                'domain' => $quote->quoteRequest->domain ?? 'maintenance',
                'type' => 'installation',
                'priority' => 'normal',
                'title' => $quote->title,
                'description' => "Réalisation du devis {$quote->displayNumber()}.\n\n".$quote->items->map(fn ($i) => '- '.$i->description.' × '.rtrim(rtrim((string) $i->quantity, '0'), '.'))->implode("\n"),
                'site_address' => $quote->quoteRequest?->site_address,
                'commune' => $quote->quoteRequest?->commune,
                'source' => 'backoffice',
            ], $by);
            $quote->update(['status' => 'converted', 'converted_to_type' => $ticket->getMorphClass(), 'converted_to_id' => $ticket->id]);
            Audit::log('quote.converted', $quote, ['ticket' => $ticket->reference], $by->id);

            return $ticket;
        });
    }

    private function numberFor(Quote $quote): string
    {
        // Les versions d'un même devis partagent le numéro de la première émission.
        $existing = Quote::query()->where('group_uuid', $quote->group_uuid)->whereNotNull('number')->value('number');

        return $existing ?? Sequence::next('quote', 'DEV');
    }

    private function assertStatus(Quote $quote, array $allowed): void
    {
        if (! in_array($quote->status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => 'Action impossible : le devis est au statut « '.(Quote::STATUSES[$quote->status] ?? $quote->status).' ».']);
        }
    }
}
