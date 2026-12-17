<?php

namespace App\Services;

use App\Models\ExchangeRate;
use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Sequence;
use App\Models\StockLocation;
use App\Models\Supplier;
use App\Models\User;
use App\Support\BrandedPdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Achats (M07) : demande d'achat → validation → bon de commande BC-AAAA-NNNN → réceptions totales ou partielles.
 * Séparation des responsabilités : l'auteur d'une demande ne peut pas la valider lui-même.
 */
class PurchaseService
{
    public function __construct(private StockService $stock) {}

    public function newRequestReference(): string
    {
        return Sequence::next('purchase_request', 'DA');
    }

    public function submit(PurchaseRequest $r, ?User $by = null): void
    {
        if ($r->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'Seule une demande en brouillon peut être soumise.']);
        }
        if (! $r->items()->exists()) {
            throw ValidationException::withMessages(['items' => 'Ajoutez au moins un article à la demande.']);
        }
        $r->update(['status' => 'submitted']);
        Audit::log('purchase_request.submitted', $r, ['ref' => $r->reference], $by?->id);
    }

    public function decide(PurchaseRequest $r, bool $approve, User $by, ?string $note = null): void
    {
        if (! $by->can('stock.approve')) {
            throw ValidationException::withMessages(['status' => 'Vous n\'avez pas le droit de valider les demandes d\'achat.']);
        }
        if ($r->status !== 'submitted') {
            throw ValidationException::withMessages(['status' => 'Cette demande n\'est pas en attente de validation.']);
        }
        if ((int) $r->requested_by === (int) $by->id) {
            throw ValidationException::withMessages(['status' => 'Vous ne pouvez pas valider votre propre demande.']);
        }
        if (! $approve && blank($note)) {
            throw ValidationException::withMessages(['decision_note' => 'Indiquez le motif du refus.']);
        }
        $r->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note]);
        Audit::log($approve ? 'purchase_request.approved' : 'purchase_request.rejected', $r, ['ref' => $r->reference], $by->id);
    }

    /** Une demande validée devient un bon de commande (brouillon) chez le fournisseur choisi, aux prix d'achat connus. */
    public function toOrder(PurchaseRequest $r, Supplier $supplier, ?User $by = null): PurchaseOrder
    {
        if ($r->status !== 'approved') {
            throw ValidationException::withMessages(['status' => 'Seule une demande validée peut être transformée en bon de commande.']);
        }

        return DB::transaction(function () use ($r, $supplier, $by) {
            $po = PurchaseOrder::query()->create([
                'supplier_id' => $supplier->id, 'purchase_request_id' => $r->id, 'project_id' => $r->project_id,
                'currency' => $supplier->currency ?: 'USD', 'created_by' => $by?->id,
                'expected_on' => $supplier->lead_time_days ? today(config('elecinfo.timezone'))->addDays($supplier->lead_time_days) : null,
            ]);
            foreach ($r->items()->with('item')->get() as $i => $line) {
                $price = $line->item ? $line->item->suppliers()->whereKey($supplier->id)->first()?->pivot : null;
                $po->items()->create([
                    'stock_item_id' => $line->stock_item_id, 'description' => $line->description, 'quantity' => $line->quantity,
                    'unit' => $line->item?->unit ?? 'u', 'unit_price' => $price?->unit_price ?? 0, 'position' => $i + 1,
                ]);
            }
            $this->recalculate($po);
            $r->update(['status' => 'ordered']);
            Audit::log('purchase_order.created', $po, ['request' => $r->reference, 'supplier' => $supplier->name], $by?->id);

            return $po;
        });
    }

    /** Demande d'achat préremplie à partir des suggestions de réapprovisionnement. */
    public function requestFromSuggestions(array $rows, User $by): PurchaseRequest
    {
        if (! $rows) {
            throw ValidationException::withMessages(['items' => 'Aucun article sous le seuil.']);
        }

        return DB::transaction(function () use ($rows, $by) {
            $r = PurchaseRequest::query()->create(['reference' => $this->newRequestReference(), 'reason' => 'Réapprovisionnement (articles sous le seuil)', 'requested_by' => $by->id]);
            foreach ($rows as $row) {
                $r->items()->create(['stock_item_id' => $row['item']->id, 'description' => $row['item']->sku.' — '.$row['item']->name, 'quantity' => $row['suggested']]);
            }
            Audit::log('purchase_request.from_suggestions', $r, ['lines' => count($rows)], $by->id);

            return $r;
        });
    }

    public function recalculate(PurchaseOrder $po): void
    {
        $total = $po->items()->get()->sum(fn ($i) => round((float) $i->quantity * (float) $i->unit_price, 2));
        $po->forceFill(['total' => round($total, 2)])->save();
    }

    public function issue(PurchaseOrder $po, ?User $by = null): void
    {
        if ($po->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'Ce bon de commande est déjà émis.']);
        }
        if (! $po->items()->exists()) {
            throw ValidationException::withMessages(['items' => 'Ajoutez au moins une ligne.']);
        }
        if ($po->items()->where('unit_price', '<=', 0)->exists()) {
            throw ValidationException::withMessages(['items' => 'Chaque ligne doit avoir un prix d\'achat.']);
        }
        $rate = ExchangeRate::rateOn(today(config('elecinfo.timezone')));
        if ($po->currency === 'CDF' && ! $rate) {
            throw ValidationException::withMessages(['currency' => 'Saisissez le taux de change du jour avant d\'émettre un bon de commande en CDF.']);
        }
        DB::transaction(function () use ($po, $rate, $by) {
            $this->recalculate($po);
            $po->forceFill(['number' => Sequence::next('purchase_order', 'BC'), 'status' => 'issued', 'issued_at' => now(), 'exchange_rate' => $rate])->save();
            Audit::log('purchase_order.issued', $po, ['number' => $po->number, 'total' => (float) $po->total], $by?->id);
        });
    }

    public function cancel(PurchaseOrder $po, ?User $by = null): void
    {
        if (! in_array($po->status, ['draft', 'issued'], true)) {
            throw ValidationException::withMessages(['status' => 'Un bon de commande déjà reçu, même partiellement, ne s\'annule pas.']);
        }
        $po->update(['status' => 'cancelled']);
        Audit::log('purchase_order.cancelled', $po, ['number' => $po->number], $by?->id);
    }

    /**
     * Réception avec contrôle. $lines : [purchase_order_item_id => ['quantity' => acceptée, 'rejected' => refusée, 'reason' => ?, 'serials' => []]].
     * Seule la quantité acceptée entre en stock et diminue le reliquat ; une réception partielle laisse le bon ouvert.
     */
    public function receive(PurchaseOrder $po, array $lines, StockLocation $location, User $by, ?string $deliveryRef = null, ?string $notes = null): GoodsReceipt
    {
        if (! $po->isOpen()) {
            throw ValidationException::withMessages(['status' => 'Ce bon de commande n\'attend pas de livraison.']);
        }

        return DB::transaction(function () use ($po, $lines, $location, $by, $deliveryRef, $notes) {
            $items = $po->items()->with('item')->get()->keyBy('id');
            $receipt = GoodsReceipt::query()->create([
                'reference' => Sequence::next('goods_receipt', 'REC'), 'purchase_order_id' => $po->id, 'stock_location_id' => $location->id,
                'received_on' => today(config('elecinfo.timezone')), 'delivery_note_ref' => $deliveryRef, 'notes' => $notes, 'user_id' => $by->id,
            ]);
            $any = false;
            foreach ($lines as $id => $l) {
                $poItem = $items->get((int) $id);
                $qty = round((float) ($l['quantity'] ?? 0), 2);
                $rejected = round((float) ($l['rejected'] ?? 0), 2);
                if (! $poItem || ($qty <= 0 && $rejected <= 0)) {
                    continue;
                }
                if ($qty < 0 || $rejected < 0 || $qty > $poItem->remaining() + 0.0001) {
                    throw ValidationException::withMessages(['lines' => 'Quantité reçue supérieure au reliquat pour « '.$poItem->description.' » (reste '.num($poItem->remaining(), 2, 'fr').').']);
                }
                if ($rejected > 0 && blank($l['reason'] ?? null)) {
                    throw ValidationException::withMessages(['lines' => 'Indiquez le motif du refus pour « '.$poItem->description.' ».']);
                }
                $serials = array_values(array_filter((array) ($l['serials'] ?? [])));
                $receipt->items()->create([
                    'purchase_order_item_id' => $poItem->id, 'quantity' => $qty, 'rejected_qty' => $rejected,
                    'rejection_reason' => $l['reason'] ?? null, 'serials' => $serials ?: null,
                ]);
                if ($qty > 0) {
                    $poItem->update(['received_qty' => round((float) $poItem->received_qty + $qty, 2)]);
                    if ($poItem->item) {
                        $this->stock->receive($poItem->item, $location, $qty, $this->unitCostUsd($po, (float) $poItem->unit_price), 'purchase', $po, $by, $serials, 'Réception '.$receipt->reference);
                    }
                }
                $any = true;
            }
            if (! $any) {
                throw ValidationException::withMessages(['lines' => 'Saisissez au moins une quantité reçue ou refusée.']);
            }
            $complete = $po->items()->get()->every(fn ($i) => $i->remaining() <= 0);
            $po->update(['status' => $complete ? 'received' : 'partially_received', 'received_at' => $complete ? now() : null]);
            Audit::log('purchase_order.received', $po, ['receipt' => $receipt->reference, 'complete' => $complete], $by->id);

            return $receipt;
        });
    }

    public function unitCostUsd(PurchaseOrder $po, float $price): float
    {
        if ($po->currency === 'USD') {
            return $price;
        }
        $rate = (float) ($po->exchange_rate ?: ExchangeRate::rateOn(today(config('elecinfo.timezone'))));
        if ($rate <= 0) {
            throw ValidationException::withMessages(['currency' => 'Taux de change manquant pour valoriser la réception.']);
        }

        return round($price / $rate, 4);
    }

    public function pdf(PurchaseOrder $po): string
    {
        $po->loadMissing(['supplier', 'items', 'project', 'creator']);

        return BrandedPdf::render('pdf.purchase-order', ['po' => $po]);
    }
}
