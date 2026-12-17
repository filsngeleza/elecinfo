<?php

namespace App\Filament\Resources\CampaignResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\CampaignResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCampaigns extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = CampaignResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouvelle campagne')];
    }
}
