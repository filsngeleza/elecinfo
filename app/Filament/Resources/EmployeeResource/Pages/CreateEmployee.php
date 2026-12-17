<?php

namespace App\Filament\Resources\EmployeeResource\Pages;

use App\Filament\Resources\EmployeeResource;
use Filament\Resources\Pages\CreateRecord;

class CreateEmployee extends CreateRecord
{
    protected static string $resource = EmployeeResource::class;

    protected function getRedirectUrl(): string
    {
        return EmployeeResource::hasPage('view') ? EmployeeResource::getUrl('view', ['record' => $this->record]) : EmployeeResource::getUrl('index');
    }
}
