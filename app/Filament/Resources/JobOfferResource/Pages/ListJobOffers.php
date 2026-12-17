<?php

namespace App\Filament\Resources\JobOfferResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\JobOfferResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListJobOffers extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = JobOfferResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
