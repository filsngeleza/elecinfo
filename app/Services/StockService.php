<?php

namespace App\Services;

use App\Filament\Resources\StockItemResource;
use App\Models\ExchangeRate;
use App\Models\PurchaseOrderItem;
use App\Models\StockItem;
use App\Models\StockLevel;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\StockSerial;
use App\Models\Supplier;
use App\Models\TicketMaterial;
use App\Models\User;
use App\Notifications\StaffAlert;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Stocks (M07).
 * - Disponible = stock physique − réservations actives ; le matériel réservé n'est plus vendable.
 * - Toute sortie a un motif (projet, intervention, vente, perte, retour) ; projet et intervention exigent le dossier lié.
 * - Mouvements immuables : chaque mouvement mémorise le stock total et le coût moyen pondéré après lui,
 *   ce qui donne la valorisation à n'importe quelle date.
 * - Coût moyen pondéré (CMP) : à chaque entrée achetée, CMP = (Q × CMP + q × coût) / (Q + q). Les sorties,
 *   transferts et ajustements se font au CMP courant sans le modifier. Méthode à faire valider par le comptable.
 */
class StockService
{
    public function receive(StockItem $item, StockLocation $location, float $qty, float $unitCostUsd, string $reason, ?Model $source = null, ?User $by = null, array $serials = [], ?string $notes = null, ?string $transferGroup = null): StockMovement
    {
        if ($qty <= 0) {
            throw ValidationException::withMessages(['quantity' => 'La quantité doit être positive.']);
        }
        // Ajustement d'inventaire : quantités seulement, les numéros de série se régularisent par entrée ou sortie.
        $serials = $reason === 'inventory' ? [] : $this->checkSerials($item, $qty, $serials, true);

        return DB::transaction(function () use ($item, $location, $qty, $unitCostUsd, $reason, $source, $by, $serials, $notes, $transferGroup) {
            $item = StockItem::query()->lockForUpdate()->findOrFail($item->id);
            $before = $item->physical();
            $avg = (float) $item->avg_cost;
            if (in_array($reason, ['purchase', 'initial'], true)) {
                $base = max(0.0, $before);
                $avg = $base + $qty > 0 ? ($base * $avg + $qty * $unitCostUsd) / ($base + $qty) : $unitCostUsd;
            }
            $cost = in_array($reason, ['purchase', 'initial'], true) ? $unitCostUsd : (float) $item->avg_cost;
            $this->bump($item, $location, $qty);
            $item->forceFill(['avg_cost' => round($avg, 4)])->save();

            $mv = $this->record($item, $location, 'in', $qty, $reason, $cost, $avg, $before + $qty, $source, $by, $serials, $notes, $transferGroup);
            foreach ($serials as $s) {
                StockSerial::query()->updateOrCreate(['serial' => $s], ['stock_item_id' => $item->id, 'stock_location_id' => $location->id, 'status' => 'in_stock', 'out_movement_id' => null]);
            }
            if (! $item->isLow() && $item->low_stock_alerted_on) {
                $item->forceFill(['low_stock_alerted_on' => null])->save();
            }

            return $mv;
        });
    }

    public function issue(StockItem $item, StockLocation $location, float $qty, string $reason, ?Model $source = null, ?User $by = null, array $serials = [], ?string $notes = null): StockMovement
    {
        if (! in_array($reason, StockMovement::OUT_REASONS, true)) {
            throw ValidationException::withMessages(['reason' => 'Indiquez le motif de la sortie (projet, intervention, vente, perte ou retour).']);
        }
        if (in_array($reason, ['project', 'ticket'], true) && ! $source) {
            throw ValidationException::withMessages(['source' => 'Une sortie pour un projet ou une intervention doit indiquer le dossier concerné.']);
        }
        if (in_array($reason, ['sale', 'loss', 'return'], true) && ! $source && blank($notes)) {
            throw ValidationException::withMessages(['notes' => 'Précisez la sortie (référence de vente, constat de perte, retour fournisseur).']);
        }

        return $this->takeOut($item, $location, $qty, $reason, $source, $by, $serials, $notes);
    }

    public function transfer(StockItem $item, StockLocation $from, StockLocation $to, float $qty, ?User $by = null, array $serials = [], ?string $notes = null): array
    {
        if ($from->is($to)) {
            throw ValidationException::withMessages(['to' => 'Choisissez un emplacement de destination différent.']);
        }

        return DB::transaction(function () use ($item, $from, $to, $qty, $by, $serials, $notes) {
            $group = (string) Str::uuid();
            $out = $this->takeOut($item, $from, $qty, 'transfer', null, $by, $serials, $notes, $group, false);
            $in = $this->receive($item->fresh(), $to, $qty, (float) $item->fresh()->avg_cost, 'transfer', null, $by, $serials, $notes, $group);
            Audit::log('stock.transfer', $item, ['from' => $from->label(), 'to' => $to->label(), 'qty' => $qty], $by?->id);

            return [$out, $in];
        });
    }

    public function reserve(StockItem $item, float $qty, Model $for, ?User $by = null, ?string $notes = null): StockReservation
    {
        return DB::transaction(function () use ($item, $qty, $for, $by, $notes) {
            $item = StockItem::query()->lockForUpdate()->findOrFail($item->id);
            if ($qty <= 0) {
                throw ValidationException::withMessages(['quantity' => 'La quantité doit être positive.']);
            }
            if ($qty > $item->available()) {
                throw ValidationException::withMessages(['quantity' => 'Quantité disponible insuffisante ('.num($item->available(), 2, 'fr').' '.$item->unit.').']);
            }
            $r = StockReservation::query()->create([
                'stock_item_id' => $item->id, 'quantity' => $qty, 'reservable_type' => $for->getMorphClass(), 'reservable_id' => $for->getKey(),
                'user_id' => $by?->id, 'notes' => $notes,
            ]);
            Audit::log('stock.reserved', $r, ['item' => $item->sku, 'qty' => $qty], $by?->id);
            $this->checkLow($item);

            return $r;
        });
    }

    public function release(StockReservation $r, ?User $by = null): void
    {
        if ($r->status !== 'active') {
            throw ValidationException::withMessages(['status' => 'Cette réservation n\'est plus active.']);
        }
        $r->update(['status' => 'released']);
        Audit::log('stock.released', $r, ['qty' => $r->remaining()], $by?->id);
    }

    /** Matériel d'intervention validé par un responsable (M13) : sortie de stock automatique. */
    public function onMaterialValidated(TicketMaterial $m): void
    {
        if ($m->stock_movement_id || $m->status !== 'validated') {
            return;
        }
        // Article choisi au bordereau par le technicien : l'article de stock lié à cette ligne de prix.
        $itemId = $m->stock_item_id ?: ($m->price_item_id ? StockItem::query()->where('price_item_id', $m->price_item_id)->where('active', true)->value('id') : null);
        $item = $itemId ? StockItem::query()->find($itemId) : null;
        if (! $item) {
            return;
        }
        $m->forceFill(['stock_item_id' => $item->id])->saveQuietly();
        $location = $this->locationFor($item, (float) $m->quantity);
        try {
            if (! $location) {
                throw ValidationException::withMessages(['stock' => 'Aucun emplacement n\'a la quantité nécessaire.']);
            }
            $mv = $this->issue($item, $location, (float) $m->quantity, 'ticket', $m->ticket, $m->validated_by ? User::query()->find($m->validated_by) : null, [], 'Matériel validé : '.$m->description);
            $m->forceFill(['stock_movement_id' => $mv->id])->saveQuietly();
        } catch (ValidationException $e) {
            // Le matériel a déjà été utilisé sur le terrain : on ne bloque pas la validation, on signale l'écart.
            $this->alertManagers('Sortie de stock à régulariser : '.$item->name, ($m->ticket?->reference ?? '').' · '.num((float) $m->quantity, 2, 'fr').' '.$item->unit.' · '.collect($e->errors())->flatten()->first(), $item);
        }
    }

    /** Alerte de rupture : le gestionnaire est notifié le jour même, une fois par jour au plus. */
    public function checkLow(StockItem $item): void
    {
        $today = today(config('elecinfo.timezone'));
        if ($item->isLow()) {
            if (! $item->low_stock_alerted_on || ! $item->low_stock_alerted_on->isSameDay($today)) {
                $item->forceFill(['low_stock_alerted_on' => $today])->save();
                $this->alertManagers('Stock sous le seuil : '.$item->name, $item->sku.' · disponible '.num($item->available(), 2, 'fr').' '.$item->unit.' (seuil '.num((float) $item->min_qty, 2, 'fr').').', $item);
            }
        } elseif ($item->low_stock_alerted_on) {
            $item->forceFill(['low_stock_alerted_on' => null])->save();
        }
    }

    /**
     * Suggestions de réapprovisionnement : articles dont le disponible, augmenté des quantités déjà commandées,
     * est au niveau du seuil ou en dessous. Quantité suggérée = max(quantité de réapprovisionnement, manque jusqu'au seuil).
     *
     * @return list<array{item: StockItem, available: float, on_order: float, suggested: float, supplier: ?Supplier}>
     */
    public function reorderSuggestions(): array
    {
        $rows = [];
        foreach (StockItem::query()->where('active', true)->where('min_qty', '>', 0)->orderBy('name')->get() as $item) {
            $available = $item->available();
            $onOrder = (float) PurchaseOrderItem::query()->where('stock_item_id', $item->id)
                ->whereHas('order', fn ($q) => $q->whereIn('status', ['draft', 'issued', 'partially_received']))
                ->selectRaw('COALESCE(SUM(quantity - received_qty), 0) AS r')->value('r');
            if ($available + $onOrder > (float) $item->min_qty) {
                continue;
            }
            $suggested = max((float) $item->reorder_qty, (float) $item->min_qty - $available - $onOrder);
            $rows[] = ['item' => $item, 'available' => $available, 'on_order' => $onOrder, 'suggested' => round($suggested, 2), 'supplier' => $item->preferredSupplier()];
        }

        return $rows;
    }

    /**
     * Valorisation au CMP à une date : pour chaque article, stock total et CMP après le dernier mouvement du jour.
     *
     * @return array{date: Carbon, rows: list<array{item: StockItem, qty: float, avg_cost: float, value: float}>, total_usd: float, rate: ?float, total_cdf: ?float}
     */
    public function valuation(Carbon $date): array
    {
        $end = $date->copy()->timezone(config('elecinfo.timezone'))->endOfDay()->utc();
        $rows = [];
        $total = 0.0;
        foreach (StockItem::query()->orderBy('name')->get() as $item) {
            $last = StockMovement::query()->where('stock_item_id', $item->id)->where('moved_at', '<=', $end)->orderByDesc('moved_at')->orderByDesc('id')->first();
            if (! $last || (float) $last->qty_after == 0.0) {
                continue;
            }
            $value = round((float) $last->qty_after * (float) $last->avg_cost_after, 2);
            $rows[] = ['item' => $item, 'qty' => (float) $last->qty_after, 'avg_cost' => (float) $last->avg_cost_after, 'value' => $value];
            $total += $value;
        }
        $rate = ExchangeRate::rateOn($date);

        return ['date' => $date, 'rows' => $rows, 'total_usd' => round($total, 2), 'rate' => $rate, 'total_cdf' => $rate ? round($total * $rate, 2) : null];
    }

    public function adjust(StockItem $item, StockLocation $location, float $delta, Model $source, ?User $by, ?string $notes = null): ?StockMovement
    {
        if (abs($delta) < 0.005) {
            return null;
        }

        return $delta > 0
            ? $this->receive($item, $location, $delta, (float) $item->avg_cost, 'inventory', $source, $by, [], $notes)
            : $this->takeOut($item, $location, -$delta, 'inventory', $source, $by, [], $notes, null, false);
    }

    private function takeOut(StockItem $item, StockLocation $location, float $qty, string $reason, ?Model $source, ?User $by, array $serials, ?string $notes, ?string $transferGroup = null, bool $checkAvailability = true): StockMovement
    {
        if ($qty <= 0) {
            throw ValidationException::withMessages(['quantity' => 'La quantité doit être positive.']);
        }
        $serials = $reason === 'inventory' ? [] : $this->checkSerials($item, $qty, $serials, false, $location);

        return DB::transaction(function () use ($item, $location, $qty, $reason, $source, $by, $serials, $notes, $transferGroup, $checkAvailability) {
            $item = StockItem::query()->lockForUpdate()->findOrFail($item->id);
            $here = $item->physical($location->id);
            if ($qty > $here + 0.0001) {
                throw ValidationException::withMessages(['quantity' => 'Stock insuffisant à cet emplacement ('.num($here, 2, 'fr').' '.$item->unit.').']);
            }
            if ($checkAvailability) {
                $mine = $source ? StockReservation::query()->where('stock_item_id', $item->id)->where('status', 'active')
                    ->where('reservable_type', $source->getMorphClass())->where('reservable_id', $source->getKey())->orderBy('id')->get() : collect();
                $fromReservations = min($qty, (float) $mine->sum(fn ($r) => $r->remaining()));
                if ($qty - $fromReservations > $item->available() + 0.0001) {
                    throw ValidationException::withMessages(['quantity' => 'Quantité réservée pour d\'autres dossiers : disponible '.num(max(0, $item->available()), 2, 'fr').' '.$item->unit.'.']);
                }
                $left = $fromReservations;
                foreach ($mine as $r) {
                    if ($left <= 0) {
                        break;
                    }
                    $take = min($left, $r->remaining());
                    $consumed = round((float) $r->consumed + $take, 2);
                    $r->update(['consumed' => $consumed, 'status' => $consumed >= (float) $r->quantity ? 'consumed' : 'active']);
                    $left -= $take;
                }
            }
            $before = $item->physical();
            $this->bump($item, $location, -$qty);
            $mv = $this->record($item, $location, 'out', $qty, $reason, (float) $item->avg_cost, (float) $item->avg_cost, $before - $qty, $source, $by, $serials, $notes, $transferGroup);
            if ($serials) {
                StockSerial::query()->whereIn('serial', $serials)->update(['status' => 'out', 'out_movement_id' => $mv->id, 'stock_location_id' => null]);
            }
            if ($reason !== 'transfer') {
                $this->checkLow($item);
            }

            return $mv;
        });
    }

    private function bump(StockItem $item, StockLocation $location, float $delta): void
    {
        $level = StockLevel::query()->firstOrCreate(['stock_item_id' => $item->id, 'stock_location_id' => $location->id], ['quantity' => 0]);
        $level->update(['quantity' => round((float) $level->quantity + $delta, 2)]);
    }

    private function record(StockItem $item, StockLocation $location, string $direction, float $qty, string $reason, float $cost, float $avg, float $after, ?Model $source, ?User $by, array $serials, ?string $notes, ?string $group): StockMovement
    {
        $mv = StockMovement::query()->create([
            'stock_item_id' => $item->id, 'stock_location_id' => $location->id, 'direction' => $direction, 'quantity' => $qty, 'reason' => $reason,
            'unit_cost' => round($cost, 4), 'avg_cost_after' => round($avg, 4), 'qty_after' => round($after, 2),
            'source_type' => $source?->getMorphClass(), 'source_id' => $source?->getKey(), 'transfer_group' => $group,
            'serials' => $serials ?: null, 'notes' => $notes, 'user_id' => $by?->id ?? auth()->id(), 'moved_at' => now(),
        ]);
        Audit::log('stock.'.$direction, $mv, ['item' => $item->sku, 'qty' => $qty, 'reason' => $reason, 'location' => $location->id], $by?->id);

        return $mv;
    }

    /** @return list<string> */
    private function checkSerials(StockItem $item, float $qty, array $serials, bool $incoming, ?StockLocation $location = null): array
    {
        if (! $item->serial_tracked) {
            return [];
        }
        $serials = array_values(array_unique(array_filter(array_map(fn ($s) => trim((string) $s), $serials))));
        if (fmod($qty, 1.0) != 0.0 || count($serials) !== (int) $qty) {
            throw ValidationException::withMessages(['serials' => 'Article suivi par numéro de série : saisissez exactement '.(int) $qty.' numéro(s), un par unité.']);
        }
        $known = StockSerial::query()->whereIn('serial', $serials)->get()->keyBy('serial');
        foreach ($serials as $s) {
            $row = $known->get($s);
            if ($incoming && $row && ($row->status === 'in_stock' || (int) $row->stock_item_id !== $item->id)) {
                throw ValidationException::withMessages(['serials' => 'Le numéro de série '.$s.' existe déjà.']);
            }
            if (! $incoming && (! $row || $row->status !== 'in_stock' || (int) $row->stock_item_id !== $item->id || ($location && (int) $row->stock_location_id !== $location->id))) {
                throw ValidationException::withMessages(['serials' => 'Le numéro de série '.$s.' n\'est pas en stock à cet emplacement.']);
            }
        }

        return $serials;
    }

    private function locationFor(StockItem $item, float $qty): ?StockLocation
    {
        $default = StockLocation::default();
        if ($default && $item->physical($default->id) >= $qty) {
            return $default;
        }
        $level = StockLevel::query()->where('stock_item_id', $item->id)->where('quantity', '>=', $qty)->orderByDesc('quantity')->first();

        return $level?->location;
    }

    private function alertManagers(string $title, string $body, StockItem $item): void
    {
        try {
            $url = StockItemResource::getUrl('view', ['record' => $item], panel: 'admin');
            foreach (User::role('gestionnaire_stock')->where('is_active', true)->get() as $u) {
                $u->notify(new StaffAlert($title, $body, $url));
            }
        } catch (Throwable $e) {
            report($e); // e-mail indisponible : la notification de la cloche est déjà enregistrée ou l'erreur journalisée
        }
    }
}
