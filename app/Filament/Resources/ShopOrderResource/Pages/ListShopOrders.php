<?php

namespace App\Filament\Resources\ShopOrderResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\ShopOrderResource;
use Filament\Resources\Pages\ListRecords;

class ListShopOrders extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = ShopOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
