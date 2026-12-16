<?php

namespace App\Filament\Resources\ClientResource\Pages;

use App\Filament\Resources\ClientResource;
use Filament\Resources\Pages\CreateRecord;

class CreateClient extends CreateRecord
{
    protected static string $resource = ClientResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Sans droit d'affectation, le dossier revient à son créateur (le champ désactivé n'est pas fiable côté client).
        if (! auth()->user()->can('crm.assign')) {
            $data['owner_id'] = auth()->id();
        }
        if (! empty($data['marketing_consent'])) {
            $data['marketing_consent_at'] = now();
        }

        return $data;
    }
}
