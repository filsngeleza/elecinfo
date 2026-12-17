<?php

namespace App\Filament\Resources\ClientResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\ClientResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListClients extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = ClientResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
