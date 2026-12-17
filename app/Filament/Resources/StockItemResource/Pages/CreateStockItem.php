<?php

namespace App\Filament\Resources\StockItemResource\Pages;

use App\Filament\Resources\StockItemResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStockItem extends CreateRecord
{
    protected static string $resource = StockItemResource::class;

    protected function getRedirectUrl(): string
    {
        return StockItemResource::hasPage('view') ? StockItemResource::getUrl('view', ['record' => $this->record]) : StockItemResource::getUrl('index');
    }
}
