<?php

namespace App\Filament\Pages;

use App\Filament\Resources\InvoiceResource;
use App\Filament\Resources\PurchaseRequestResource;
use App\Services\PurchaseService;
use App\Services\StockService;
use Filament\Pages\Page;

/** Suggestions de commande pour les articles sous le seuil (M07), transformables en demande d'achat. */
class ReorderSuggestions extends Page
{
    protected string $view = 'filament.pages.reorder-suggestions';

    protected static string|\UnitEnum|null $navigationGroup = 'Stocks';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-light-bulb';

    protected static ?string $navigationLabel = 'Réapprovisionnement';

    protected static ?string $title = 'Suggestions de réapprovisionnement';

    protected static ?string $slug = 'stocks/reapprovisionnement';

    protected static ?int $navigationSort = 4;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('stock.view') ?? false;
    }

    public function rows(): array
    {
        return app(StockService::class)->reorderSuggestions();
    }

    public function createRequest()
    {
        abort_unless(auth()->user()->can('purchases.request'), 403);
        $r = InvoiceResource::run(fn () => app(PurchaseService::class)->requestFromSuggestions($this->rows(), auth()->user()), 'Demande d\'achat créée en brouillon.');

        return $r ? redirect(PurchaseRequestResource::getUrl('edit', ['record' => $r])) : null;
    }
}
