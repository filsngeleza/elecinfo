<?php

namespace App\Filament\Resources\CaseStudyResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\CaseStudyResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCaseStudys extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = CaseStudyResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
