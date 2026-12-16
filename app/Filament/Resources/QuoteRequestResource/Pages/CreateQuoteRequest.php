<?php

namespace App\Filament\Resources\QuoteRequestResource\Pages;

use App\Filament\Resources\QuoteRequestResource;
use App\Models\Sequence;
use Filament\Resources\Pages\CreateRecord;

/** Saisie d'une demande reçue par téléphone, WhatsApp ou au bureau. */
class CreateQuoteRequest extends CreateRecord
{
    protected static string $resource = QuoteRequestResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return [...$data, 'reference' => Sequence::next('quote_request', 'DMD'), 'source' => 'backoffice', 'user_id' => auth()->id()];
    }

    protected function getRedirectUrl(): string
    {
        return QuoteRequestResource::getUrl('view', ['record' => $this->record]);
    }
}
