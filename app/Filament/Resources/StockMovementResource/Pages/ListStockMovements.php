<?php

namespace App\Filament\Resources\StockMovementResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\StockMovementResource;
use Filament\Resources\Pages\ListRecords;

class ListStockMovements extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = StockMovementResource::class;
}
