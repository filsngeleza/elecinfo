<?php

namespace App\Filament\Resources\PurchaseOrderResource\Pages;

use App\Filament\Resources\PurchaseOrderResource;
use App\Services\PurchaseService;
use Filament\Resources\Pages\EditRecord;

class EditPurchaseOrder extends EditRecord
{
    protected static string $resource = PurchaseOrderResource::class;

    protected function afterSave(): void
    {
        app(PurchaseService::class)->recalculate($this->record);
    }

    protected function getRedirectUrl(): string
    {
        return PurchaseOrderResource::hasPage('view') ? PurchaseOrderResource::getUrl('view', ['record' => $this->record]) : PurchaseOrderResource::getUrl('index');
    }
}
