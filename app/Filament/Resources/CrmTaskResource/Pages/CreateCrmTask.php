<?php

namespace App\Filament\Resources\CrmTaskResource\Pages;

use App\Filament\Resources\CrmTaskResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCrmTask extends CreateRecord
{
    protected static string $resource = CrmTaskResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (! auth()->user()->can('crm.assign')) {
            $data['assigned_to'] = auth()->id();
        }

        return $data;
    }
}
