<?php

namespace App\Filament\Resources\SupplierResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\SupplierResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSuppliers extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = SupplierResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouveau fournisseur')];
    }
}
