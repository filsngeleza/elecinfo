<?php

namespace App\Filament\Resources\ToolResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\ToolResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTools extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = ToolResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
