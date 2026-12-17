<?php

namespace App\Filament\Resources\MaintenanceContractResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\MaintenanceContractResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMaintenanceContracts extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = MaintenanceContractResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouveau contrat')];
    }
}
