<?php

namespace App\Filament\Resources\DiscountCodeResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\DiscountCodeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListDiscountCodes extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = DiscountCodeResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouveau code')];
    }
}
