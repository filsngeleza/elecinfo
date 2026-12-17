<?php

namespace App\Filament\Resources\WarehouseResource\Pages;

use App\Filament\Resources\WarehouseResource;
use Filament\Resources\Pages\CreateRecord;

class CreateWarehouse extends CreateRecord
{
    protected static string $resource = WarehouseResource::class;

    protected function getRedirectUrl(): string
    {
        return WarehouseResource::hasPage('view') ? WarehouseResource::getUrl('view', ['record' => $this->record]) : WarehouseResource::getUrl('index');
    }
}
