<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Equipment;
use App\Models\Ticket;
use Illuminate\Support\Carbon;

/**
 * Indicateurs de fiabilité et de service (M11). Formules (toutes en heures, sur une période [début, fin]) :
 *
 *   Temps d'observation T   = fin − max(début, date d'installation)
 *   Indisponibilité D       = Σ durée des pannes à l'intérieur de la période (une panne non réparée court jusqu'à la fin)
 *   Nombre de pannes n      = pannes commencées dans la période
 *   MTBF                    = (T − D) / n                 (temps moyen de bon fonctionnement entre pannes ; non défini si n = 0)
 *   MTTR                    = Σ (remise en service − panne) / r, sur les r pannes de la période déjà réparées
 *   Disponibilité           = (T − D) / T × 100 %
 *   Délai d'intervention    = arrivée du technicien − signalement (création de l'intervention)
 *   SLA respecté            = arrivée ≤ échéance SLA ; un SLA dépassé (ou sans arrivée après l'échéance) est compté en écart.
 */
class ReliabilityMetrics
{
    /** @return array{hours: float, downtime: float, failures: int, mtbf: float|null, mttr: float|null, availability: float|null} */
    public function forEquipment(Equipment $eq, Carbon $from, Carbon $to): array
    {
        $start = $eq->installed_on && $eq->installed_on->gt($from) ? $eq->installed_on->copy()->startOfDay() : $from->copy();
        $hours = max(0.0, $start->diffInHours($to));
        $failures = $eq->relationLoaded('failures') ? $eq->failures : $eq->failures()->get();

        $downtime = 0.0;
        $n = 0;
        $repairHours = 0.0;
        $repaired = 0;
        foreach ($failures as $f) {
            $fStart = $f->failed_at->max($start);
            $fEnd = ($f->restored_at ?? $to)->min($to);
            if ($fEnd->gt($fStart)) {
                $downtime += $fStart->diffInHours($fEnd);
            }
            if ($f->failed_at->betweenIncluded($start, $to)) {
                $n++;
                if ($f->restored_at) {
                    $repairHours += $f->failed_at->diffInHours($f->restored_at);
                    $repaired++;
                }
            }
        }
        $downtime = min($downtime, $hours);

        return [
            'hours' => round($hours, 2),
            'downtime' => round($downtime, 2),
            'failures' => $n,
            'mtbf' => $n > 0 ? round(($hours - $downtime) / $n, 2) : null,
            'mttr' => $repaired > 0 ? round($repairHours / $repaired, 2) : null,
            'availability' => $hours > 0 ? round(($hours - $downtime) / $hours * 100, 2) : null,
        ];
    }

    /** Engagements de service sur les interventions d'un ensemble d'équipements. */
    public function sla(iterable $equipmentIds, Carbon $from, Carbon $to): array
    {
        $tickets = Ticket::query()->whereIn('equipment_id', collect($equipmentIds)->all())
            ->whereBetween('created_at', [$from->copy()->utc(), $to->copy()->utc()])
            ->whereNotNull('sla_response_due_at')->get();
        $arrived = $tickets->whereNotNull('arrived_at');
        $avg = $arrived->isNotEmpty() ? round($arrived->avg(fn (Ticket $t) => $t->responseMinutes()) / 60, 2) : null;

        return [
            'tickets' => $tickets->count(),
            'breached' => $tickets->where('sla_breached', true)->count(),
            'respected' => $tickets->where('sla_breached', false)->whereNotNull('arrived_at')->count(),
            'avg_response_hours' => $avg,
            'compliance' => $tickets->count() ? round($tickets->where('sla_breached', false)->count() / $tickets->count() * 100, 1) : null,
        ];
    }

    /** Rapport de disponibilité d'un client : une ligne par équipement, plus le respect des SLA. */
    public function clientReport(Client $client, Carbon $from, Carbon $to): array
    {
        $equipment = Equipment::query()->where('client_id', $client->id)->where('status', '!=', 'decommissioned')
            ->with(['site', 'failures', 'contract'])->orderBy('code')->get();

        return [
            'rows' => $equipment->map(fn (Equipment $eq) => ['equipment' => $eq, ...$this->forEquipment($eq, $from, $to)])->all(),
            'sla' => $this->sla($equipment->pluck('id'), $from, $to),
        ];
    }
}
