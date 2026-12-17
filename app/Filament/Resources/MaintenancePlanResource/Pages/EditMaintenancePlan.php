<?php

namespace App\Filament\Resources\MaintenancePlanResource\Pages;

use App\Filament\Resources\MaintenancePlanResource;
use App\Services\MaintenanceService;
use Filament\Resources\Pages\EditRecord;

class EditMaintenancePlan extends EditRecord
{
    protected static string $resource = MaintenancePlanResource::class;

    protected function afterSave(): void
    {
        if ($this->record->active) {
            app(MaintenanceService::class)->syncPlan($this->record);
        }
    }
}
