<?php

namespace App\Filament\Resources\ShopCategoryResource\Pages;

use App\Filament\Resources\ShopCategoryResource;
use Filament\Resources\Pages\EditRecord;

class EditShopCategory extends EditRecord
{
    protected static string $resource = ShopCategoryResource::class;

    protected function getRedirectUrl(): string
    {
        return ShopCategoryResource::hasPage('view') ? ShopCategoryResource::getUrl('view', ['record' => $this->record]) : ShopCategoryResource::getUrl('index');
    }
}
