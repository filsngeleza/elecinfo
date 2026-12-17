<?php

namespace App\Filament\Support;

/** Palette et options communes des graphiques du tableau de bord, aux couleurs de la charte ELECINFO. */
class ChartStyle
{
    public const GREEN = '#0B5E33';

    public const LEAF = '#1A8C44';

    public const AMBER = '#F2A007';

    public const INK = '#0C1E26';

    /** Couleurs successives pour les catégories (domaines, statuts, sources). */
    public const PALETTE = ['#0B5E33', '#F2A007', '#1A8C44', '#5B7A86', '#5FB37A', '#C97A00', '#3F7F99', '#A3B8AE', '#7A5C2E', '#D9534F'];

    public static function colors(int $n): array
    {
        return array_map(fn ($i) => self::PALETTE[$i % count(self::PALETTE)], range(0, max(0, $n - 1)));
    }

    public static function alpha(string $hex, float $a): string
    {
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');

        return "rgba($r, $g, $b, $a)";
    }

    /** Options d'un graphique à axes (barres, courbes) : légende en bas, grille discrète, entiers seulement. */
    public static function axes(bool $legend = false, bool $integers = true, bool $horizontal = false): array
    {
        $value = ['beginAtZero' => true, 'grid' => ['color' => 'rgba(127,127,127,0.12)'], 'border' => ['display' => false]];
        if ($integers) {
            $value['ticks'] = ['precision' => 0];
        }
        $category = ['grid' => ['display' => false], 'border' => ['display' => false]];

        return [
            'locale' => 'fr-FR',
            'maintainAspectRatio' => false,
            'indexAxis' => $horizontal ? 'y' : 'x',
            'interaction' => ['intersect' => false, 'mode' => 'index'],
            'plugins' => ['legend' => ['display' => $legend, 'position' => 'bottom', 'labels' => ['usePointStyle' => true, 'boxWidth' => 8]]],
            'scales' => $horizontal ? ['x' => $value, 'y' => $category] : ['x' => $category, 'y' => $value],
        ];
    }

    /** Options d'un anneau : légende à droite, trou large. */
    public static function doughnut(): array
    {
        return [
            'locale' => 'fr-FR',
            'maintainAspectRatio' => false,
            'cutout' => '62%',
            'plugins' => ['legend' => ['display' => true, 'position' => 'right', 'labels' => ['usePointStyle' => true, 'boxWidth' => 8]]],
            'scales' => ['x' => ['display' => false], 'y' => ['display' => false]],
        ];
    }
}
