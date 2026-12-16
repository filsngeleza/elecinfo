<?php

namespace App\Filament\Resources\QuoteResource\Pages;

use App\Filament\Resources\QuoteResource;
use App\Models\Client;
use App\Services\QuoteService;
use Filament\Resources\Pages\EditRecord;

class EditQuote extends EditRecord
{
    protected static string $resource = QuoteResource::class;

    protected function getHeaderActions(): array
    {
        return static::getResource()::editHeaderActions();
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        abort_unless($this->record->status === 'draft', 403);
        abort_unless(Client::query()->visibleTo(auth()->user())->whereKey($data['client_id'])->exists(), 403);

        return $data;
    }

    protected function afterSave(): void
    {
        app(QuoteService::class)->recalculate($this->record);
    }

    protected function getRedirectUrl(): string
    {
        return QuoteResource::getUrl('view', ['record' => $this->record]);
    }
}
