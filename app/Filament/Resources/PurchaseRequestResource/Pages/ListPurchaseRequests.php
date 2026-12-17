<?php

namespace App\Filament\Resources\PurchaseRequestResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\PurchaseRequestResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPurchaseRequests extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = PurchaseRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouvelle demande')];
    }
}
