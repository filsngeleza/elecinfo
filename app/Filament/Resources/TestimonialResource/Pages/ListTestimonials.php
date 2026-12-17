<?php

namespace App\Filament\Resources\TestimonialResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\TestimonialResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTestimonials extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = TestimonialResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
