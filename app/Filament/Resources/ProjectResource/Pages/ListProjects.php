<?php

namespace App\Filament\Resources\ProjectResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\ProjectResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProjects extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = ProjectResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
