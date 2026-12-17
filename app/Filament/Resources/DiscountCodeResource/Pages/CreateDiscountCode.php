<?php

namespace App\Filament\Resources\DiscountCodeResource\Pages;

use App\Filament\Resources\DiscountCodeResource;
use Filament\Resources\Pages\CreateRecord;

class CreateDiscountCode extends CreateRecord
{
    protected static string $resource = DiscountCodeResource::class;

    protected function getRedirectUrl(): string
    {
        return DiscountCodeResource::hasPage('view') ? DiscountCodeResource::getUrl('view', ['record' => $this->record]) : DiscountCodeResource::getUrl('index');
    }
}
