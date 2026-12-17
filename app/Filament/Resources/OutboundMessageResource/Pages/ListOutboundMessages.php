<?php

namespace App\Filament\Resources\OutboundMessageResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\OutboundMessageResource;
use Filament\Resources\Pages\ListRecords;

class ListOutboundMessages extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = OutboundMessageResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
