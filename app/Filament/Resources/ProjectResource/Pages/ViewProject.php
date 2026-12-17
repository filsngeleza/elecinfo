<?php

namespace App\Filament\Resources\ProjectResource\Pages;

use App\Filament\Resources\ProjectResource;
use Filament\Resources\Pages\ViewRecord;

class ViewProject extends ViewRecord
{
    protected static string $resource = ProjectResource::class;

    protected function getHeaderActions(): array
    {
        return ProjectResource::headerActions();
    }

    public function getTitle(): string
    {
        return $this->record->code.' · '.$this->record->title;
    }
}
