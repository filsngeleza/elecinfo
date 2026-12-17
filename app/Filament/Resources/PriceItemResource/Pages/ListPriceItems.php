<?php

namespace App\Filament\Resources\PriceItemResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\PriceItemResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPriceItems extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = PriceItemResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
