<?php

namespace App\Filament\Resources\WarehouseResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\WarehouseResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListWarehouses extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = WarehouseResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouvel entrepôt')];
    }
}
