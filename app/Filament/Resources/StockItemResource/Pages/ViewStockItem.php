<?php

namespace App\Filament\Resources\StockItemResource\Pages;

use App\Filament\Resources\StockItemResource;
use Filament\Resources\Pages\ViewRecord;

class ViewStockItem extends ViewRecord
{
    protected static string $resource = StockItemResource::class;

    protected function getHeaderActions(): array
    {
        return StockItemResource::lifecycleActions();
    }

    public function getTitle(): string
    {
        return $this->record->sku.' · '.$this->record->name;
    }
}
