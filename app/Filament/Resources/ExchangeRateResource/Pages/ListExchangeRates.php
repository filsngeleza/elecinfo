<?php

namespace App\Filament\Resources\ExchangeRateResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\ExchangeRateResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListExchangeRates extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = ExchangeRateResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouveau taux')];
    }
}
