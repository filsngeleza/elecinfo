<?php

namespace App\Filament\Resources\QuoteRequestResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\QuoteRequestResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListQuoteRequests extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = QuoteRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
