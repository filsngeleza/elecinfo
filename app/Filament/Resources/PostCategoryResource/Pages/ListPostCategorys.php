<?php

namespace App\Filament\Resources\PostCategoryResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\PostCategoryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPostCategorys extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = PostCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
