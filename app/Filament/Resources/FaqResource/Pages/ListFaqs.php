<?php

namespace App\Filament\Resources\FaqResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\FaqResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListFaqs extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = FaqResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
