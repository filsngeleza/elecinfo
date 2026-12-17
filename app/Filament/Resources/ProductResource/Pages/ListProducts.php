<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\ProductResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProducts extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
