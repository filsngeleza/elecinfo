<?php

namespace App\Filament\Resources\MaintenancePlanResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\MaintenancePlanResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMaintenancePlans extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = MaintenancePlanResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouveau plan')];
    }
}
