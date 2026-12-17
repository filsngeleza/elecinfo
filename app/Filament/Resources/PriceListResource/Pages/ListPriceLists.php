<?php

namespace App\Filament\Resources\PriceListResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\PriceListResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPriceLists extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = PriceListResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouvelle grille')];
    }
}
