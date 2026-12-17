<?php

namespace App\Filament\Resources\PurchaseOrderResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\PurchaseOrderResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPurchaseOrders extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = PurchaseOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouveau bon de commande')];
    }
}
