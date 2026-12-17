<?php

namespace App\Filament\Resources\TeamResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\TeamResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTeams extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = TeamResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouvelle équipe')];
    }
}
