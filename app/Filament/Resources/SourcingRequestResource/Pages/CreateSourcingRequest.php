<?php

namespace App\Filament\Resources\SourcingRequestResource\Pages;

use App\Filament\Resources\SourcingRequestResource;
use App\Services\SupplierService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateSourcingRequest extends CreateRecord
{
    protected static string $resource = SourcingRequestResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(SupplierService::class)->openSourcing($data, auth()->user());
    }

    protected function getRedirectUrl(): string
    {
        return SourcingRequestResource::hasPage('view') ? SourcingRequestResource::getUrl('view', ['record' => $this->record]) : SourcingRequestResource::getUrl('index');
    }
}
