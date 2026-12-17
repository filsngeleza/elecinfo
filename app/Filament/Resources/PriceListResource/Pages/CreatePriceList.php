<?php

namespace App\Filament\Resources\PriceListResource\Pages;

use App\Filament\Resources\PriceListResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePriceList extends CreateRecord
{
    protected static string $resource = PriceListResource::class;

    protected function getRedirectUrl(): string
    {
        return PriceListResource::hasPage('view') ? PriceListResource::getUrl('view', ['record' => $this->record]) : PriceListResource::getUrl('index');
    }
}
