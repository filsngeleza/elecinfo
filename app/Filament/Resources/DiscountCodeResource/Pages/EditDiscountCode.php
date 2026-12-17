<?php

namespace App\Filament\Resources\DiscountCodeResource\Pages;

use App\Filament\Resources\DiscountCodeResource;
use Filament\Resources\Pages\EditRecord;

class EditDiscountCode extends EditRecord
{
    protected static string $resource = DiscountCodeResource::class;

    protected function getRedirectUrl(): string
    {
        return DiscountCodeResource::hasPage('view') ? DiscountCodeResource::getUrl('view', ['record' => $this->record]) : DiscountCodeResource::getUrl('index');
    }
}
