<?php

namespace App\Filament\Resources\MessageTemplateResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\MessageTemplateResource;
use Filament\Resources\Pages\ListRecords;

class ListMessageTemplates extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = MessageTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
