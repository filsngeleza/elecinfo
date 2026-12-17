<?php

namespace App\Filament\Resources\SkillResource\Pages;

use App\Filament\Resources\SkillResource;
use Filament\Resources\Pages\EditRecord;

class EditSkill extends EditRecord
{
    protected static string $resource = SkillResource::class;

    protected function getRedirectUrl(): string
    {
        return SkillResource::hasPage('view') ? SkillResource::getUrl('view', ['record' => $this->record]) : SkillResource::getUrl('index');
    }
}
