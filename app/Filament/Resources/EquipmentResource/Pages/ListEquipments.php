<?php

namespace App\Filament\Resources\EquipmentResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\EquipmentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListEquipments extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = EquipmentResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouvel équipement')];
    }
}
