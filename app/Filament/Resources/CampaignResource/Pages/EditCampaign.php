<?php

namespace App\Filament\Resources\CampaignResource\Pages;

use App\Filament\Resources\CampaignResource;
use Filament\Resources\Pages\EditRecord;

class EditCampaign extends EditRecord
{
    protected static string $resource = CampaignResource::class;

    protected function getRedirectUrl(): string
    {
        return CampaignResource::hasPage('view') ? CampaignResource::getUrl('view', ['record' => $this->record]) : CampaignResource::getUrl('index');
    }
}
