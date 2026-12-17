<?php

namespace App\Filament\Resources\QuoteResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\QuoteResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListQuotes extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = QuoteResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
