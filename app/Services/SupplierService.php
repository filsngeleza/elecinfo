<?php

namespace App\Services;

use App\Filament\Resources\SupplierResource;
use App\Models\ExchangeRate;
use App\Models\PurchaseOrder;
use App\Models\Sequence;
use App\Models\SourcingOffer;
use App\Models\SourcingRequest;
use App\Models\Supplier;
use App\Models\SupplierDocument;
use App\Models\SupplierRating;
use App\Models\ThirdPartyContract;
use App\Models\User;
use App\Notifications\StaffAlert;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Fournisseurs et partenaires (M15).
 * - Total acheté par période : bons de commande émis (hors brouillons et annulés), convertis en USD au taux figé.
 * - Livraison à l'heure : bons entièrement reçus au plus tard à la date promise / bons entièrement reçus ayant une date promise.
 * - Note moyenne : moyenne des critères qualité, délai, prix (1 à 5).
 * - Échéances : contrats (fin − préavis − délai d'alerte) et documents administratifs (expirés ou expirant sous 30 jours).
 */
class SupplierService
{
    public const DOCUMENT_ALERT_DAYS = 30;

    public function __construct(private DocumentService $documents) {}

    /** @return array{orders: int, total_usd: float} */
    public function purchased(Supplier $s, Carbon $from, Carbon $to): array
    {
        $orders = PurchaseOrder::query()->where('supplier_id', $s->id)->whereNotIn('status', ['draft', 'cancelled'])
            ->whereNotNull('issued_at')->where('issued_at', '>=', $from->copy()->startOfDay()->utc())->where('issued_at', '<=', $to->copy()->endOfDay()->utc())->get();

        return [
            'orders' => $orders->count(),
            'total_usd' => round($orders->sum(fn (PurchaseOrder $po) => $po->currency === 'USD' ? (float) $po->total : ((float) $po->exchange_rate > 0 ? (float) $po->total / (float) $po->exchange_rate : 0)), 2),
        ];
    }

    /** @return array{measured: int, on_time: int, rate: float|null, avg_promised_days: float|null, avg_real_days: float|null} */
    public function delivery(Supplier $s): array
    {
        $tz = config('elecinfo.timezone');
        $orders = PurchaseOrder::query()->where('supplier_id', $s->id)->where('status', 'received')->whereNotNull('expected_on')->whereNotNull('received_at')->get();
        $onTime = $orders->filter(fn (PurchaseOrder $po) => $po->received_at->timezone($tz)->startOfDay()->lte($po->expected_on))->count();
        $withIssue = $orders->whereNotNull('issued_at');

        return [
            'measured' => $orders->count(),
            'on_time' => $onTime,
            'rate' => $orders->count() ? round($onTime / $orders->count() * 100, 1) : null,
            'avg_promised_days' => $withIssue->isNotEmpty() ? round($withIssue->avg(fn ($po) => $po->issued_at->timezone($tz)->startOfDay()->diffInDays($po->expected_on)), 1) : null,
            'avg_real_days' => $withIssue->isNotEmpty() ? round($withIssue->avg(fn ($po) => $po->issued_at->timezone($tz)->startOfDay()->diffInDays($po->received_at->timezone($tz)->startOfDay())), 1) : null,
        ];
    }

    /** @return array{count: int, quality: float|null, delay: float|null, price: float|null, overall: float|null} */
    public function averageRating(Supplier $s): array
    {
        $r = SupplierRating::query()->where('supplier_id', $s->id)
            ->selectRaw('COUNT(*) AS n, AVG(quality) AS q, AVG(delay) AS d, AVG(price) AS p')->first();
        $n = (int) $r->n;

        return [
            'count' => $n,
            'quality' => $n ? round((float) $r->q, 2) : null,
            'delay' => $n ? round((float) $r->d, 2) : null,
            'price' => $n ? round((float) $r->p, 2) : null,
            'overall' => $n ? round(((float) $r->q + (float) $r->d + (float) $r->p) / 3, 2) : null,
        ];
    }

    public function rate(Supplier $s, array $data, User $by): SupplierRating
    {
        foreach (['quality', 'delay', 'price'] as $k) {
            $v = (int) ($data[$k] ?? 0);
            if ($v < 1 || $v > 5) {
                throw ValidationException::withMessages([$k => 'Chaque critère se note de 1 à 5.']);
            }
        }
        $poId = $data['purchase_order_id'] ?? null;
        if ($poId) {
            $po = PurchaseOrder::query()->find($poId);
            if (! $po || (int) $po->supplier_id !== $s->id || ! in_array($po->status, ['partially_received', 'received'], true)) {
                throw ValidationException::withMessages(['purchase_order_id' => 'On évalue une commande reçue de ce fournisseur.']);
            }
            if (SupplierRating::query()->where('purchase_order_id', $poId)->exists()) {
                throw ValidationException::withMessages(['purchase_order_id' => 'Cette commande a déjà été évaluée.']);
            }
        }
        $rating = SupplierRating::query()->create([
            'supplier_id' => $s->id, 'purchase_order_id' => $poId, 'quality' => (int) $data['quality'], 'delay' => (int) $data['delay'],
            'price' => (int) $data['price'], 'comment' => $data['comment'] ?? null, 'user_id' => $by->id,
        ]);
        Audit::log('supplier.rated', $rating, ['supplier' => $s->name, 'overall' => $rating->overall()], $by->id);

        return $rating;
    }

    public function addDocument(Supplier $s, array $data, UploadedFile $file, User $by): SupplierDocument
    {
        return DB::transaction(function () use ($s, $data, $file, $by) {
            $doc = $this->documents->create([
                'title' => (SupplierDocument::TYPES[$data['type']] ?? 'Document').' — '.$s->name,
                'category' => 'administratif', 'documentable_type' => $s->getMorphClass(), 'documentable_id' => $s->id,
            ], $file, $by);

            return SupplierDocument::query()->create([
                'supplier_id' => $s->id, 'type' => $data['type'], 'reference' => $data['reference'] ?? null,
                'issued_on' => $data['issued_on'] ?? null, 'expires_on' => $data['expires_on'] ?? null, 'document_id' => $doc->id,
            ]);
        });
    }

    public function attachContractFile(ThirdPartyContract $c, UploadedFile $file, User $by): void
    {
        if ($c->document_id) {
            $this->documents->addVersion($c->document, $file, $by, 'Nouvelle version du contrat');

            return;
        }
        $doc = $this->documents->create(['title' => 'Contrat : '.$c->title, 'category' => 'contrat', 'documentable_type' => $c->getMorphClass(), 'documentable_id' => $c->id], $file, $by);
        $c->update(['document_id' => $doc->id]);
    }

    // ---- Consultations : comparaison d'offres pour un même besoin ----

    public function openSourcing(array $data, User $by): SourcingRequest
    {
        return SourcingRequest::query()->create([...$data, 'reference' => Sequence::next('sourcing', 'CONS'), 'created_by' => $by->id]);
    }

    /**
     * Tableau comparatif : prix converti en USD (taux du jour pour une offre en CDF), délai, garantie, note du fournisseur.
     * Les meilleures valeurs de chaque colonne sont signalées.
     *
     * @return list<array{offer: SourcingOffer, amount_usd: float|null, best_price: bool, fastest: bool, best_warranty: bool, rating: float|null, expired: bool}>
     */
    public function compare(SourcingRequest $r): array
    {
        $rate = ExchangeRate::rateOn(today(config('elecinfo.timezone')));
        $offers = $r->offers()->with('supplier')->get();
        $rows = $offers->map(fn (SourcingOffer $o) => [
            'offer' => $o,
            'amount_usd' => $o->currency === 'USD' ? (float) $o->amount : ($rate ? round((float) $o->amount / $rate, 2) : null),
            'rating' => $this->averageRating($o->supplier)['overall'],
            'expired' => $o->valid_until !== null && $o->valid_until->lt(today(config('elecinfo.timezone'))),
        ]);
        $minPrice = $rows->pluck('amount_usd')->filter(fn ($v) => $v !== null)->min();
        $minDelay = $rows->pluck('offer.lead_time_days')->filter(fn ($v) => $v !== null)->min();
        $maxWarranty = $rows->pluck('offer.warranty_months')->filter(fn ($v) => $v !== null)->max();

        return $rows->map(fn ($row) => [
            ...$row,
            'best_price' => $row['amount_usd'] !== null && $row['amount_usd'] == $minPrice,
            'fastest' => $row['offer']->lead_time_days !== null && $row['offer']->lead_time_days == $minDelay,
            'best_warranty' => $row['offer']->warranty_months !== null && $row['offer']->warranty_months == $maxWarranty,
        ])->sortBy(fn ($row) => $row['amount_usd'] ?? PHP_FLOAT_MAX)->values()->all();
    }

    public function selectOffer(SourcingRequest $r, SourcingOffer $offer, User $by, ?string $note = null): void
    {
        if (! $by->can('purchases.manage')) {
            throw ValidationException::withMessages(['offer' => 'Vous n\'avez pas le droit de retenir une offre.']);
        }
        if ($r->status !== 'open' || (int) $offer->sourcing_request_id !== $r->id) {
            throw ValidationException::withMessages(['offer' => 'Cette consultation est close ou l\'offre ne lui appartient pas.']);
        }
        if ($r->offers()->count() < 2) {
            throw ValidationException::withMessages(['offer' => 'Une comparaison demande au moins deux offres.']);
        }
        $cheapest = collect($this->compare($r))->firstWhere('best_price', true);
        if ($cheapest && $cheapest['offer']->id !== $offer->id && blank($note)) {
            throw ValidationException::withMessages(['decision_note' => 'L\'offre retenue n\'est pas la moins chère : justifiez le choix.']);
        }
        $r->update(['status' => 'decided', 'selected_offer_id' => $offer->id, 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note]);
        Audit::log('sourcing.decided', $r, ['offer' => $offer->id, 'supplier' => $offer->supplier->name, 'amount' => (float) $offer->amount, 'currency' => $offer->currency], $by->id);
    }

    // ---- Alertes d'échéance ----

    public function tickIfDue(): void
    {
        if (Cache::add('suppliers.tick', now()->toIso8601String(), 3600)) {
            try {
                $this->alertDeadlines();
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /** @return array{contracts: int, documents: int} */
    public function alertDeadlines(): array
    {
        $today = today(config('elecinfo.timezone'));
        $contracts = 0;
        foreach (ThirdPartyContract::query()->whereNotNull('ends_on')->whereNull('alerted_on')->whereDate('ends_on', '>=', $today)->with('contractable')->get() as $c) {
            if ($c->alertDate()->gt($today)) {
                continue;
            }
            $who = $c->contractable?->name ?? '—';
            $this->alert('Échéance de contrat : '.$c->title, $who.' · fin le '.$c->ends_on->format('d/m/Y').($c->notice_days ? ' · décision avant le '.$c->decisionDate()->format('d/m/Y').' (préavis '.$c->notice_days.' j)' : '').($c->auto_renew ? ' · reconduction tacite' : ''),
                $c->contractable instanceof Supplier ? SupplierResource::getUrl('view', ['record' => $c->contractable], panel: 'admin') : null);
            $c->update(['alerted_on' => $today]);
            $contracts++;
        }

        $documents = 0;
        $limit = $today->copy()->addDays(self::DOCUMENT_ALERT_DAYS);
        foreach (SupplierDocument::query()->whereNotNull('expires_on')->whereNull('alerted_on')->whereDate('expires_on', '<=', $limit)->with('supplier')->get() as $d) {
            $label = SupplierDocument::TYPES[$d->type] ?? $d->type;
            $this->alert(($d->isExpired() ? 'Document fournisseur expiré : ' : 'Document fournisseur bientôt expiré : ').$label,
                $d->supplier->name.' · expiration le '.$d->expires_on->format('d/m/Y'), SupplierResource::getUrl('view', ['record' => $d->supplier], panel: 'admin'));
            $d->update(['alerted_on' => $today]);
            $documents++;
        }

        return ['contracts' => $contracts, 'documents' => $documents];
    }

    private function alert(string $title, string $body, ?string $url): void
    {
        foreach (User::permission('suppliers.manage')->where('is_active', true)->get() as $u) {
            try {
                $u->notify(new StaffAlert($title, $body, $url));
            } catch (Throwable $e) {
                report($e);
            }
        }
    }
}
