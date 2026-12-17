<?php

namespace App\Filament\Resources\MaintenanceContractResource\Pages;

use App\Filament\Resources\MaintenanceContractResource;
use App\Services\Audit;
use Filament\Resources\Pages\CreateRecord;

class CreateMaintenanceContract extends CreateRecord
{
    protected static string $resource = MaintenanceContractResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return [...$data, 'reference' => MaintenanceContractResource::nextReference()];
    }

    protected function afterCreate(): void
    {
        Audit::log('maintenance_contract.created', $this->record, ['reference' => $this->record->reference]);
    }

    protected function getRedirectUrl(): string
    {
        return MaintenanceContractResource::getUrl('view', ['record' => $this->record]);
    }
}
