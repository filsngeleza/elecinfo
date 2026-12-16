<?php

namespace App\Filament\Resources\ClientResource\Pages;

use App\Filament\Resources\ClientResource;
use App\Services\Audit;
use Filament\Resources\Pages\EditRecord;

class EditClient extends EditRecord
{
    protected static string $resource = ClientResource::class;

    protected function getHeaderActions(): array
    {
        return static::getResource()::editHeaderActions();
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (! auth()->user()->can('crm.assign')) {
            $data['owner_id'] = $this->record->owner_id;
        } elseif (($data['owner_id'] ?? null) != $this->record->owner_id) {
            Audit::log('client.reassigned', $this->record, ['from' => $this->record->owner_id, 'to' => $data['owner_id'] ?? null]);
        }
        if (! empty($data['marketing_consent']) && ! $this->record->marketing_consent) {
            $data['marketing_consent_at'] = now();
        }

        return $data;
    }
}
