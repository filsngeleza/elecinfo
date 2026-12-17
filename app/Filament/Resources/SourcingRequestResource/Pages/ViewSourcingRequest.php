<?php

namespace App\Filament\Resources\SourcingRequestResource\Pages;

use App\Filament\Resources\SourcingRequestResource;
use Filament\Resources\Pages\ViewRecord;

class ViewSourcingRequest extends ViewRecord
{
    protected static string $resource = SourcingRequestResource::class;

    protected function getHeaderActions(): array
    {
        return SourcingRequestResource::lifecycleActions();
    }

    public function getTitle(): string
    {
        return $this->record->reference;
    }
}
