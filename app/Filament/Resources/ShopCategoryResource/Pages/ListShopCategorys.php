<?php

namespace App\Filament\Resources\ShopCategoryResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\ShopCategoryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListShopCategorys extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = ShopCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouvelle catégorie')];
    }
}
