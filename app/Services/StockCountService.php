<?php

namespace App\Services;

use App\Models\Sequence;
use App\Models\StockCount;
use App\Models\StockItem;
use App\Models\StockLevel;
use App\Models\StockLocation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Inventaires physiques (M07). Le comptage fige le stock attendu de l'emplacement ; à la validation, chaque écart
 * devient un mouvement d'ajustement tracé (motif « inventaire »). Le validateur ne peut pas être le compteur.
 */
class StockCountService
{
    public function __construct(private StockService $stock) {}

    public function open(StockLocation $location, User $by): StockCount
    {
        if (StockCount::query()->where('stock_location_id', $location->id)->where('status', 'open')->exists()) {
            throw ValidationException::withMessages(['stock_location_id' => 'Un inventaire est déjà en cours pour cet emplacement.']);
        }

        return DB::transaction(function () use ($location, $by) {
            $count = StockCount::query()->create(['reference' => Sequence::next('stock_count', 'INV'), 'stock_location_id' => $location->id, 'counted_by' => $by->id]);
            $levels = StockLevel::query()->where('stock_location_id', $location->id)->pluck('quantity', 'stock_item_id');
            $ids = $levels->keys()->merge(StockItem::query()->where('active', true)->pluck('id'))->unique();
            foreach ($ids as $id) {
                $count->lines()->create(['stock_item_id' => $id, 'expected_qty' => (float) ($levels[$id] ?? 0)]);
            }
            Audit::log('stock_count.opened', $count, ['location' => $location->label()], $by->id);

            return $count;
        });
    }

    public function validate(StockCount $count, User $by): int
    {
        if ($count->status !== 'open') {
            throw ValidationException::withMessages(['status' => 'Cet inventaire est déjà clôturé.']);
        }
        if (! $by->can('stock.inventory')) {
            throw ValidationException::withMessages(['status' => 'Vous n\'avez pas le droit de valider un inventaire.']);
        }
        if ((int) $count->counted_by === (int) $by->id) {
            throw ValidationException::withMessages(['status' => 'L\'inventaire doit être validé par une autre personne que celle qui a compté.']);
        }
        if ($count->lines()->whereNull('counted_qty')->exists()) {
            throw ValidationException::withMessages(['lines' => 'Toutes les lignes doivent être comptées (saisissez 0 si l\'article est absent).']);
        }

        return DB::transaction(function () use ($count, $by) {
            $n = 0;
            $location = $count->location;
            foreach ($count->lines()->with('item')->get() as $line) {
                // Écart = quantité comptée − quantité attendue figée à l'ouverture du comptage.
                $gap = (float) $line->counted_qty - (float) $line->expected_qty;
                if ($this->stock->adjust($line->item, $location, $gap, $count, $by, 'Inventaire '.$count->reference.($line->note ? ' : '.$line->note : ''))) {
                    $n++;
                }
            }
            $count->update(['status' => 'validated', 'validated_by' => $by->id, 'validated_at' => now()]);
            Audit::log('stock_count.validated', $count, ['adjustments' => $n], $by->id);

            return $n;
        });
    }
}
