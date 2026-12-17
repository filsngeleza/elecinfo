<?php

namespace App\Filament\Pages;

use App\Models\Client;
use App\Models\Equipment;
use App\Services\Audit;
use App\Services\ReliabilityMetrics;
use App\Support\Xlsx;
use Filament\Pages\Page;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;

/** Disponibilité, MTBF, MTTR et respect des SLA par client (M11), exportable en Excel. */
class AvailabilityReport extends Page
{
    protected string $view = 'filament.pages.availability-report';

    protected static string|\UnitEnum|null $navigationGroup = 'Maintenance';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar-square';

    protected static ?string $navigationLabel = 'Disponibilité et SLA';

    protected static ?string $title = 'Disponibilité, fiabilité et SLA';

    protected static ?string $slug = 'maintenance/disponibilite';

    protected static ?int $navigationSort = 5;

    #[Url]
    public ?int $client = null;

    #[Url]
    public int $months = 12;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('gmao.view') ?? false;
    }

    public function clients()
    {
        return Client::query()->whereHas('equipment')->orderBy('name')->pluck('name', 'id');
    }

    public function period(): array
    {
        $to = now(config('elecinfo.timezone'));
        $m = in_array($this->months, [1, 3, 6, 12, 24], true) ? $this->months : 12;

        return [$to->copy()->subMonths($m)->startOfDay(), $to];
    }

    public function report(): ?array
    {
        $client = $this->client ? Client::query()->find($this->client) : null;
        if (! $client) {
            return null;
        }
        [$from, $to] = $this->period();

        return ['client' => $client, 'from' => $from, 'to' => $to, ...app(ReliabilityMetrics::class)->clientReport($client, $from, $to)];
    }

    public function export()
    {
        $r = $this->report();
        if (! $r) {
            return null;
        }
        Audit::log('export.excel', $r['client'], ['list' => 'Disponibilité des équipements']);
        $fmt = fn ($v) => $v === null ? '' : $v;

        return Xlsx::download('disponibilite_'.Str::slug($r['client']->name).'_'.$r['to']->format('Y-m-d').'.xlsx',
            ['Équipement', 'Désignation', 'Type', 'Site', 'Heures observées', 'Indisponibilité (h)', 'Disponibilité (%)', 'Pannes', 'MTBF (h)', 'MTTR (h)'],
            collect($r['rows'])->map(fn ($row) => [
                $row['equipment']->code, $row['equipment']->name, Equipment::TYPES[$row['equipment']->type] ?? $row['equipment']->type, $row['equipment']->site?->name,
                $row['hours'], $row['downtime'], $fmt($row['availability']), $row['failures'], $fmt($row['mtbf']), $fmt($row['mttr']),
            ])->push([])->push(['SLA', 'Interventions : '.$r['sla']['tickets'], 'Dépassés : '.$r['sla']['breached'], 'Respect : '.($r['sla']['compliance'] ?? '—').' %', 'Délai moyen d\'arrivée (h) : '.($r['sla']['avg_response_hours'] ?? '—')]));
    }
}
