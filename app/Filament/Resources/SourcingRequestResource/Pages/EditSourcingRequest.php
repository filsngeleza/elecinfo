<?php

namespace App\Filament\Resources\SourcingRequestResource\Pages;

use App\Filament\Resources\SourcingRequestResource;
use Filament\Resources\Pages\EditRecord;

class EditSourcingRequest extends EditRecord
{
    protected static string $resource = SourcingRequestResource::class;

    protected function getRedirectUrl(): string
    {
        return SourcingRequestResource::hasPage('view') ? SourcingRequestResource::getUrl('view', ['record' => $this->record]) : SourcingRequestResource::getUrl('index');
    }
}
