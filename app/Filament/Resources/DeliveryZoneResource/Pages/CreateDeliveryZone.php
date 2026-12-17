<?php

namespace App\Filament\Resources\DeliveryZoneResource\Pages;

use App\Filament\Resources\DeliveryZoneResource;
use Filament\Resources\Pages\CreateRecord;

class CreateDeliveryZone extends CreateRecord
{
    protected static string $resource = DeliveryZoneResource::class;

    protected function getRedirectUrl(): string
    {
        return DeliveryZoneResource::hasPage('view') ? DeliveryZoneResource::getUrl('view', ['record' => $this->record]) : DeliveryZoneResource::getUrl('index');
    }
}
