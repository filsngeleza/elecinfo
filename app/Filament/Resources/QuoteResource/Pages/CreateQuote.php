<?php

namespace App\Filament\Resources\QuoteResource\Pages;

use App\Filament\Resources\QuoteResource;
use App\Models\Client;
use App\Services\QuoteService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Str;

class CreateQuote extends CreateRecord
{
    protected static string $resource = QuoteResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        abort_unless(Client::query()->visibleTo(auth()->user())->whereKey($data['client_id'])->exists(), 403);

        return [...$data, 'group_uuid' => (string) Str::uuid(), 'version' => 1, 'status' => 'draft', 'created_by' => auth()->id()];
    }

    protected function afterCreate(): void
    {
        app(QuoteService::class)->recalculate($this->record);
    }

    protected function getRedirectUrl(): string
    {
        return QuoteResource::getUrl('view', ['record' => $this->record]);
    }
}
