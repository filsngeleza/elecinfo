<?php

namespace App\Filament\Resources\PurchaseOrderResource\Pages;

use App\Filament\Resources\PurchaseOrderResource;
use App\Services\PurchaseService;
use Filament\Resources\Pages\CreateRecord;

class CreatePurchaseOrder extends CreateRecord
{
    protected static string $resource = PurchaseOrderResource::class;

    protected function afterCreate(): void
    {
        $this->record->forceFill(['created_by' => auth()->id()])->save();
        app(PurchaseService::class)->recalculate($this->record);
    }

    protected function getRedirectUrl(): string
    {
        return PurchaseOrderResource::hasPage('view') ? PurchaseOrderResource::getUrl('view', ['record' => $this->record]) : PurchaseOrderResource::getUrl('index');
    }
}
