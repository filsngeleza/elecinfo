<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Indicateurs du tableau de bord du back-office (KPI du cahier des charges).
 * Chaque méthode reçoit une requête déjà limitée aux droits de la personne connectée
 * (Resource::getEloquentQuery()) : un commercial ou un technicien ne voit que ses propres chiffres.
 * Les regroupements par période sont faits en PHP pour rester identiques sous MySQL et SQLite.
 */
class DashboardMetrics
{
    public const MONTHS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];

    /** Statuts de devis qui valent une réponse du client (le devis remplacé par une nouvelle version n'en est pas une). */
    public const DECIDED_QUOTES = ['accepted', 'converted', 'refused', 'expired'];

    public const WON_QUOTES = ['accepted', 'converted'];

    public const CLOSED_TICKETS = ['resolved', 'closed', 'cancelled'];

    public static function tz(): string
    {
        return config('elecinfo.timezone', 'Africa/Kinshasa');
    }

    public static function now(): Carbon
    {
        return Carbon::now(self::tz());
    }

    /** Nombre d'enregistrements par mois sur les $months derniers mois (mois en cours inclus), clé « Y-m ». */
    public function monthly(Builder $query, int $months = 12, string $column = 'created_at'): array
    {
        $start = self::now()->startOfMonth()->subMonths($months - 1);
        $out = [];
        for ($m = $start->copy(); count($out) < $months; $m->addMonth()) {
            $out[$m->format('Y-m')] = 0;
        }
        foreach ((clone $query)->where($column, '>=', $start->copy()->utc())->pluck($column) as $date) {
            $key = Carbon::parse($date)->setTimezone(self::tz())->format('Y-m');
            if (isset($out[$key])) {
                $out[$key]++;
            }
        }

        return $out;
    }

    /** Nombre d'enregistrements par semaine (lundi) sur les $weeks dernières semaines, clé « Y-m-d » du lundi. */
    public function weekly(Builder $query, int $weeks = 12, string $column = 'created_at'): array
    {
        $start = self::now()->startOfWeek()->subWeeks($weeks - 1);
        $out = [];
        for ($w = $start->copy(); count($out) < $weeks; $w->addWeek()) {
            $out[$w->toDateString()] = 0;
        }
        foreach ((clone $query)->where($column, '>=', $start->copy()->utc())->pluck($column) as $date) {
            $key = Carbon::parse($date)->setTimezone(self::tz())->startOfWeek()->toDateString();
            if (isset($out[$key])) {
                $out[$key]++;
            }
        }

        return $out;
    }

    public static function monthLabel(string $ym): string
    {
        [$y, $m] = explode('-', $ym);

        return self::MONTHS[(int) $m - 1].' '.substr($y, 2);
    }

    /** Enregistrements du mois en cours et de la même période du mois précédent (du 1er au même jour). */
    public function monthToDate(Builder $query, string $column = 'created_at'): array
    {
        $now = self::now();
        $start = $now->copy()->startOfMonth();
        $prevStart = $start->copy()->subMonthNoOverflow();
        $prevEnd = $prevStart->copy()->addDays($now->day - 1)->setTimeFrom($now)->min($start);

        return [
            'current' => (clone $query)->whereBetween($column, [$start->copy()->utc(), $now->copy()->utc()])->count(),
            'previous' => (clone $query)->whereBetween($column, [$prevStart->copy()->utc(), $prevEnd->copy()->utc()])->count(),
        ];
    }

    /**
     * Taux de conversion devis → commande (%) : devis acceptés parmi les devis ayant reçu une issue
     * (acceptés, convertis, refusés, expirés) et envoyés depuis $days jours. Null si aucun devis n'a encore d'issue.
     */
    public function quoteConversion(Builder $quotes, int $days = 90): ?float
    {
        $decided = (clone $quotes)->whereIn('status', self::DECIDED_QUOTES)->where('sent_at', '>=', now()->subDays($days));
        $total = (clone $decided)->count();
        if ($total === 0) {
            return null;
        }

        return round((clone $decided)->whereIn('status', self::WON_QUOTES)->count() / $total * 100, 1);
    }

    /**
     * Taux de respect des délais cibles des interventions (%) : interventions résolues depuis $days jours
     * avant leur échéance (due_at). Null si aucune intervention avec échéance n'a été résolue sur la période.
     */
    public function ticketSla(Builder $tickets, int $days = 30): ?float
    {
        $resolved = (clone $tickets)->whereNotNull('due_at')->whereNotNull('resolved_at')->where('resolved_at', '>=', now()->subDays($days));
        $total = (clone $resolved)->count();
        if ($total === 0) {
            return null;
        }

        return round((clone $resolved)->whereColumn('resolved_at', '<=', 'due_at')->count() / $total * 100, 1);
    }

    /** Variation en % entre deux valeurs, null si la base est nulle. */
    public static function trend(int|float $current, int|float $previous): ?int
    {
        return $previous ? (int) round(($current - $previous) / $previous * 100) : null;
    }

    public static function percent(?float $value): string
    {
        return $value === null ? '–' : str_replace('.', ',', (string) $value).' %';
    }
}
