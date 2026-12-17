<?php

namespace App\Filament\Resources\StockItemResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\StockItemResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListStockItems extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = StockItemResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouvel article')];
    }
}
