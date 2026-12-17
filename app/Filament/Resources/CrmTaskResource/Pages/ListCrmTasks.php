<?php

namespace App\Filament\Resources\CrmTaskResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\CrmTaskResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCrmTasks extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = CrmTaskResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
