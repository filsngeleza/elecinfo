<?php

namespace App\Filament\Widgets;

use App\Filament\Support\ChartStyle;
use Filament\Widgets\ChartWidget;

/**
 * Graphique interactif du tableau de bord de direction (M18) : les données sont calculées par la page
 * (BiReports, avec les filtres en cours) et transmises au montage. Infobulles et légende cliquable via Chart.js.
 * Ce widget n'est pas affiché seul sur l'accueil : il est inclus dans la page BiDashboard.
 */
class BiChart extends ChartWidget
{
    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = null;

    protected ?string $maxHeight = '260px';

    public string $title = '';

    public string $chartType = 'bar';

    /** @var array{labels: list<string>, datasets: list<array>} */
    public array $chart = ['labels' => [], 'datasets' => []];

    public bool $legend = true;

    public bool $integers = false;

    public static function canView(): bool
    {
        return auth()->user()?->can('bi.view') ?? false;
    }

    public function getHeading(): string
    {
        return $this->title;
    }

    protected function getData(): array
    {
        return $this->chart;
    }

    protected function getType(): string
    {
        return $this->chartType;
    }

    protected function getOptions(): array
    {
        return ChartStyle::axes(legend: $this->legend, integers: $this->integers);
    }
}
