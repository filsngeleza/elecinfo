<?php

namespace App\Filament\Resources\ReturnRequestResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\ReturnRequestResource;
use Filament\Resources\Pages\ListRecords;

class ListReturnRequests extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = ReturnRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
