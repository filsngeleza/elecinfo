<?php

namespace App\Filament\Resources\MaintenanceContractResource\Pages;

use App\Filament\Resources\MaintenanceContractResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewMaintenanceContract extends ViewRecord
{
    protected static string $resource = MaintenanceContractResource::class;

    protected function getHeaderActions(): array
    {
        return [EditAction::make()];
    }
}
