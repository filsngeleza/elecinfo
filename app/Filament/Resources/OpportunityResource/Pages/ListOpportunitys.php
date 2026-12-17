<?php

namespace App\Filament\Resources\OpportunityResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\OpportunityResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListOpportunitys extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = OpportunityResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
