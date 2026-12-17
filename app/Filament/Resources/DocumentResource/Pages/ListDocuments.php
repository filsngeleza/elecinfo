<?php

namespace App\Filament\Resources\DocumentResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\DocumentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListDocuments extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = DocumentResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
