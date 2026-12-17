<?php

namespace App\Filament\Resources\EmployeeResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\EmployeeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListEmployees extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = EmployeeResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouvel employé')];
    }
}
