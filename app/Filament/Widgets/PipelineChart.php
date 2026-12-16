<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\OpportunityResource;
use App\Filament\Support\ChartStyle;
use App\Models\Opportunity;
use Filament\Widgets\ChartWidget;

/** Pipeline commercial : montant des opportunités ouvertes par étape (USD). */
class PipelineChart extends ChartWidget
{
    protected static ?int $sort = 7;

    protected ?string $heading = 'Pipeline commercial';

    protected ?string $description = 'Montant des opportunités ouvertes par étape, en USD.';

    protected ?string $pollingInterval = null;

    protected ?string $maxHeight = '260px';

    public static function canView(): bool
    {
        return auth()->user()?->can('crm.view') ?? false;
    }

    protected function getData(): array
    {
        $stages = array_diff_key(Opportunity::STAGES, ['won' => 1, 'lost' => 1]);
        $rows = OpportunityResource::getEloquentQuery()->toBase()->reorder()->whereIn('stage', array_keys($stages))->where('currency', 'USD')
            ->groupBy('stage')->selectRaw('stage, count(*) as n, coalesce(sum(amount), 0) as total')->get()->keyBy('stage');

        return [
            'labels' => collect($stages)->map(fn ($label, $k) => $label.' ('.(int) ($rows[$k]->n ?? 0).')')->values()->all(),
            'datasets' => [[
                'label' => 'Montant (USD)',
                'data' => collect($stages)->keys()->map(fn ($k) => round((float) ($rows[$k]->total ?? 0), 2))->all(),
                'backgroundColor' => [ChartStyle::alpha(ChartStyle::GREEN, 0.35), ChartStyle::alpha(ChartStyle::GREEN, 0.55), ChartStyle::alpha(ChartStyle::GREEN, 0.8), ChartStyle::GREEN],
                'borderRadius' => 6,
                'maxBarThickness' => 26,
            ]],
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): array
    {
        return ChartStyle::axes(integers: false, horizontal: true);
    }
}
