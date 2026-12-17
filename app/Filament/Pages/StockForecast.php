<?php

namespace App\Filament\Pages;

use App\Ai\Assist;
use Filament\Pages\Page;

/** Prévision des besoins de stock (M19) : activée article par article à partir de 12 mois d'historique. */
class StockForecast extends Page
{
    protected string $view = 'filament.pages.stock-forecast';

    protected static string|\UnitEnum|null $navigationGroup = 'Stocks';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-trending-up';

    protected static ?string $navigationLabel = 'Prévision des besoins';

    protected static ?string $title = 'Prévision des besoins';

    protected static ?string $slug = 'stock/prevision';

    protected static ?int $navigationSort = 30;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('stock.view') ?? false;
    }

    public function getData(): array
    {
        return app(Assist::class)->stockForecast();
    }
}
