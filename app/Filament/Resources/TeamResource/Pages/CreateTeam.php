<?php

namespace App\Filament\Resources\TeamResource\Pages;

use App\Filament\Resources\TeamResource;
use Filament\Resources\Pages\CreateRecord;

class CreateTeam extends CreateRecord
{
    protected static string $resource = TeamResource::class;

    protected function getRedirectUrl(): string
    {
        return TeamResource::hasPage('view') ? TeamResource::getUrl('view', ['record' => $this->record]) : TeamResource::getUrl('index');
    }
}
