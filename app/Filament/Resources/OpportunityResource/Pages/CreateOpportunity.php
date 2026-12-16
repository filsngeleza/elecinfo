<?php

namespace App\Filament\Resources\OpportunityResource\Pages;

use App\Filament\Resources\OpportunityResource;
use App\Models\Client;
use Filament\Resources\Pages\CreateRecord;

class CreateOpportunity extends CreateRecord
{
    protected static string $resource = OpportunityResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        abort_unless(Client::query()->visibleTo(auth()->user())->whereKey($data['client_id'])->exists(), 403);
        if (! auth()->user()->can('crm.assign')) {
            $data['owner_id'] = auth()->id();
        }

        return $data;
    }
}
