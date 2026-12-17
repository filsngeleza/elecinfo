<?php

namespace App\Filament\Resources\SourcingRequestResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\SourcingRequestResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSourcingRequests extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = SourcingRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouvelle consultation')];
    }
}
