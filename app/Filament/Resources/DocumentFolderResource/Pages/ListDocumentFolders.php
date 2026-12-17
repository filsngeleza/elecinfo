<?php

namespace App\Filament\Resources\DocumentFolderResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\DocumentFolderResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListDocumentFolders extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = DocumentFolderResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
