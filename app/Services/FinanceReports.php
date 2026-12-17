<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Project;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Rapports financiers (M08) : chiffre d'affaires, encaissements par mode, balance âgée des créances,
 * dépenses et rentabilité des projets. Filtrables par période, domaine et devise.
 * Les montants ne sont jamais convertis d'une devise à l'autre : chaque devise a ses propres totaux.
 */
class FinanceReports
{
    public const AGING_BUCKETS = ['0-30' => '0 à 30 jours', '31-60' => '31 à 60 jours', '61-90' => '61 à 90 jours', '90+' => 'Plus de 90 jours'];

    public function __construct(private InvoiceService $invoices) {}

    /** Chiffre d'affaires HT et TTC par devise (factures d'acompte et définitives, moins les avoirs ; pro forma exclues). */
    public function revenue(string $from, string $to, ?string $domain = null, ?string $currency = null): array
    {
        $rows = Invoice::query()->whereIn('type', [...Invoice::REVENUE_TYPES, 'credit_note'])
            ->whereNotIn('status', ['draft', 'cancelled'])
            ->whereDate('issued_on', '>=', $from)->whereDate('issued_on', '<=', $to)
            ->when($domain, fn ($q) => $q->where('domain', $domain))
            ->when($currency, fn ($q) => $q->where('currency', $currency))
            ->get();

        return $rows->groupBy('currency')->map(function (Collection $list) {
            $ttc = $list->sum(fn (Invoice $i) => $i->isCreditNote() ? -(float) $i->total : (float) $i->total - (float) $i->deposits_deducted);
            $ht = $list->sum(fn (Invoice $i) => $this->invoices->revenueHt($i));

            return ['ht' => round($ht, 2), 'tax' => round($ttc - $ht, 2), 'ttc' => round($ttc, 2), 'count' => $list->where('type', '!=', 'credit_note')->count(), 'credit_notes' => $list->where('type', 'credit_note')->count()];
        })->all();
    }

    /** Encaissements par mode de paiement et par devise sur la période. */
    public function collections(string $from, string $to, ?string $currency = null): array
    {
        return Payment::query()->whereDate('received_on', '>=', $from)->whereDate('received_on', '<=', $to)
            ->when($currency, fn ($q) => $q->where('currency', $currency))
            ->selectRaw('currency, method, SUM(amount) as total, COUNT(*) as n')
            ->groupBy('currency', 'method')->get()
            ->groupBy('currency')
            ->map(fn ($g) => $g->mapWithKeys(fn ($r) => [$r->method => ['total' => round((float) $r->total, 2), 'count' => (int) $r->n]])->all())
            ->all();
    }

    /** Balance âgée : reste à payer par client, classé selon l'ancienneté de la facture à la date d'arrêté. */
    public function aging(?string $asOf = null, ?string $domain = null, ?string $currency = null): array
    {
        $ref = Carbon::parse($asOf ?? today(config('elecinfo.timezone')));
        $invoices = Invoice::query()->receivable()->where('balance', '>', 0)
            ->whereDate('issued_on', '<=', $ref)
            ->when($domain, fn ($q) => $q->where('domain', $domain))
            ->when($currency, fn ($q) => $q->where('currency', $currency))
            ->with('client')->get();

        $rows = [];
        $totals = [];
        foreach ($invoices as $inv) {
            $bucket = self::bucket((int) $inv->issued_on->diffInDays($ref));
            $key = $inv->client_id.'|'.$inv->currency;
            $rows[$key] ??= ['client' => $inv->client->name, 'currency' => $inv->currency, '0-30' => 0.0, '31-60' => 0.0, '61-90' => 0.0, '90+' => 0.0, 'total' => 0.0];
            $rows[$key][$bucket] += (float) $inv->balance;
            $rows[$key]['total'] += (float) $inv->balance;
            $totals[$inv->currency] ??= ['0-30' => 0.0, '31-60' => 0.0, '61-90' => 0.0, '90+' => 0.0, 'total' => 0.0];
            $totals[$inv->currency][$bucket] += (float) $inv->balance;
            $totals[$inv->currency]['total'] += (float) $inv->balance;
        }

        return ['rows' => array_values(collect($rows)->sortByDesc('total')->all()), 'totals' => $totals];
    }

    public static function bucket(int $days): string
    {
        return match (true) {
            $days <= 30 => '0-30',
            $days <= 60 => '31-60',
            $days <= 90 => '61-90',
            default => '90+',
        };
    }

    /** Dépenses par catégorie et par devise ; nombre de dépenses sans justificatif. */
    public function expenses(string $from, string $to, ?string $domain = null, ?string $currency = null): array
    {
        $list = Expense::query()->whereDate('spent_on', '>=', $from)->whereDate('spent_on', '<=', $to)
            ->when($domain, fn ($q) => $q->where('domain', $domain))
            ->when($currency, fn ($q) => $q->where('currency', $currency))
            ->get();

        return [
            'by_currency' => $list->groupBy('currency')->map(fn ($g) => [
                'total' => round((float) $g->sum('amount'), 2),
                'categories' => $g->groupBy('category')->map(fn ($c) => round((float) $c->sum('amount'), 2))->all(),
            ])->all(),
            'without_receipt' => $list->whereNull('document_id')->count(),
        ];
    }

    /**
     * Rentabilité par projet : recettes HT facturées (converties dans la devise du projet au taux de chaque facture)
     * moins les coûts réels du projet (M05).
     */
    public function projectMargins(?string $domain = null): Collection
    {
        return Project::query()->with(['client'])->withSum('expenses', 'amount')
            ->when($domain, fn ($q) => $q->where('type', $domain))
            ->orderByDesc('id')->get()
            ->map(fn (Project $p) => $this->projectMargin($p));
    }

    public function projectMargin(Project $project): array
    {
        $invoices = Invoice::query()->where('project_id', $project->id)->whereIn('type', [...Invoice::REVENUE_TYPES, 'credit_note'])
            ->whereNotIn('status', ['draft', 'cancelled'])->get();
        $revenue = 0.0;
        $unconverted = 0;
        foreach ($invoices as $inv) {
            $ht = $this->invoices->revenueHt($inv);
            if ($inv->currency !== $project->currency) {
                $rate = (float) $inv->exchange_rate;
                if ($rate <= 0) {
                    $unconverted++;

                    continue;
                }
                $ht = $inv->currency === 'CDF' ? $ht / $rate : $ht * $rate;
            }
            $revenue += $ht;
        }
        $costs = (float) ($project->expenses_sum_amount ?? $project->expenses()->sum('amount'));
        $margin = round($revenue - $costs, 2);

        return [
            'project' => $project,
            'code' => $project->code,
            'name' => $project->title,
            'currency' => $project->currency,
            'revenue' => round($revenue, 2),
            'costs' => round($costs, 2),
            'margin' => $margin,
            'margin_pct' => $revenue > 0 ? round($margin / $revenue * 100, 1) : null,
            'unconverted' => $unconverted,
        ];
    }
}
