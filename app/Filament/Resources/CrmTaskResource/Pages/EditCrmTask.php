<?php

namespace App\Filament\Resources\CrmTaskResource\Pages;

use App\Filament\Resources\CrmTaskResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCrmTask extends EditRecord
{
    protected static string $resource = CrmTaskResource::class;

    protected function getHeaderActions(): array
    {
        return static::getResource()::editHeaderActions();
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (! auth()->user()->can('crm.assign')) {
            $data['assigned_to'] = $this->record->assigned_to;
        }

        return $data;
    }
}
