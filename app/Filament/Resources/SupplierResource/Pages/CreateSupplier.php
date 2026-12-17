<?php

namespace App\Filament\Resources\SupplierResource\Pages;

use App\Filament\Resources\SupplierResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSupplier extends CreateRecord
{
    protected static string $resource = SupplierResource::class;

    protected function getRedirectUrl(): string
    {
        return SupplierResource::hasPage('view') ? SupplierResource::getUrl('view', ['record' => $this->record]) : SupplierResource::getUrl('index');
    }
}
