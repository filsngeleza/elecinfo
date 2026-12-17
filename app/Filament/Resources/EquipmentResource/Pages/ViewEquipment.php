<?php

namespace App\Filament\Resources\EquipmentResource\Pages;

use App\Filament\Resources\EquipmentResource;
use Filament\Resources\Pages\ViewRecord;

class ViewEquipment extends ViewRecord
{
    protected static string $resource = EquipmentResource::class;

    protected function getHeaderActions(): array
    {
        return EquipmentResource::lifecycleActions();
    }

    public function getTitle(): string
    {
        return $this->record->code.' · '.$this->record->name;
    }
}
