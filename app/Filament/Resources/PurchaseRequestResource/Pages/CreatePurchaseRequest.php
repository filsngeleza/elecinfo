<?php

namespace App\Filament\Resources\PurchaseRequestResource\Pages;

use App\Filament\Resources\PurchaseRequestResource;
use App\Services\PurchaseService;
use Filament\Resources\Pages\CreateRecord;

class CreatePurchaseRequest extends CreateRecord
{
    protected static string $resource = PurchaseRequestResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return [...$data, 'reference' => app(PurchaseService::class)->newRequestReference(), 'requested_by' => auth()->id(), 'status' => 'draft'];
    }

    protected function getRedirectUrl(): string
    {
        return PurchaseRequestResource::hasPage('view') ? PurchaseRequestResource::getUrl('view', ['record' => $this->record]) : PurchaseRequestResource::getUrl('index');
    }
}
