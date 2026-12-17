<?php

namespace App\Filament\Resources\PostResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\PostResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPosts extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = PostResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
