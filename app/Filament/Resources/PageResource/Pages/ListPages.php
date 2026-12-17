<?php

namespace App\Filament\Resources\PageResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\PageResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPages extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = PageResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
