<?php

namespace App\Filament\Resources\MaintenancePlanResource\Pages;

use App\Filament\Resources\MaintenancePlanResource;
use App\Services\MaintenanceService;
use Filament\Resources\Pages\CreateRecord;

class CreateMaintenancePlan extends CreateRecord
{
    protected static string $resource = MaintenancePlanResource::class;

    protected function afterCreate(): void
    {
        app(MaintenanceService::class)->syncPlan($this->record); // échéances créées pour les équipements de ce type
    }
}
