<?php

namespace App\Filament\Resources\DeliveryZoneResource\Pages;

use App\Filament\Resources\DeliveryZoneResource;
use Filament\Resources\Pages\EditRecord;

class EditDeliveryZone extends EditRecord
{
    protected static string $resource = DeliveryZoneResource::class;

    protected function getRedirectUrl(): string
    {
        return DeliveryZoneResource::hasPage('view') ? DeliveryZoneResource::getUrl('view', ['record' => $this->record]) : DeliveryZoneResource::getUrl('index');
    }
}
