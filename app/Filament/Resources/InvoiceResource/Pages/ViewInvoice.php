<?php

namespace App\Filament\Resources\InvoiceResource\Pages;

use App\Filament\Resources\InvoiceResource;
use App\Models\Invoice;
use Filament\Resources\Pages\ViewRecord;

class ViewInvoice extends ViewRecord
{
    protected static string $resource = InvoiceResource::class;

    protected function getHeaderActions(): array
    {
        return InvoiceResource::lifecycleActions();
    }

    public function getTitle(): string
    {
        return Invoice::TYPES[$this->record->type].' '.$this->record->displayNumber();
    }
}
