<?php

namespace App\Filament\Resources\OpportunityResource\Pages;

use App\Filament\Resources\OpportunityResource;
use App\Models\Client;
use Filament\Resources\Pages\EditRecord;

class EditOpportunity extends EditRecord
{
    protected static string $resource = OpportunityResource::class;

    protected function getHeaderActions(): array
    {
        return static::getResource()::editHeaderActions();
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        abort_unless(Client::query()->visibleTo(auth()->user())->whereKey($data['client_id'])->exists(), 403);
        if (! auth()->user()->can('crm.assign')) {
            $data['owner_id'] = $this->record->owner_id;
        }

        return $data;
    }
}
