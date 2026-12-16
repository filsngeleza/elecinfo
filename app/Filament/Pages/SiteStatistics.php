<?php

namespace App\Filament\Pages;

use App\Services\VisitStats;
use Filament\Pages\Page;
use Livewire\Attributes\Url;

/** Fréquentation du site public : mesure interne, sans cookie ni donnée personnelle. */
class SiteStatistics extends Page
{
    protected string $view = 'filament.pages.site-statistics';

    protected static string|\UnitEnum|null $navigationGroup = 'Suivi du site';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?string $navigationLabel = 'Statistiques';

    protected static ?string $title = 'Statistiques de visite';

    protected static ?string $slug = 'statistiques';

    protected static ?int $navigationSort = 1;

    public const PERIODS = [7 => '7 jours', 30 => '30 jours', 90 => '90 jours', 365 => '12 mois'];

    #[Url]
    public int $days = 30;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('stats.view') ?? false;
    }

    public function setDays(int $days): void
    {
        $this->days = array_key_exists($days, self::PERIODS) ? $days : 30;
    }

    public function getSummary(): array
    {
        return app(VisitStats::class)->summary(array_key_exists($this->days, self::PERIODS) ? $this->days : 30);
    }

    public static function trend(int $cur, int $prev): ?string
    {
        if ($prev === 0) {
            return null;
        }
        $pct = (int) round(($cur - $prev) / $prev * 100);

        return ($pct >= 0 ? '+' : '').$pct.' % par rapport à la période précédente';
    }
}
