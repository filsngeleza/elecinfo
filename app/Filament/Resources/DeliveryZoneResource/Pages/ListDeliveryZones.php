<?php

namespace App\Filament\Resources\DeliveryZoneResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\DeliveryZoneResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListDeliveryZones extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = DeliveryZoneResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouvelle zone')];
    }
}
