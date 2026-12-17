<?php

namespace App\Filament\Resources\SkillResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\SkillResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSkills extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = SkillResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouvelle compétence')];
    }
}
