<?php

namespace App\Filament\Resources\ServiceResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\ServiceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListServices extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = ServiceResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
