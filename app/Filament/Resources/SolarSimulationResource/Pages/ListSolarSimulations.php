<?php

namespace App\Filament\Resources\SolarSimulationResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\SolarSimulationResource;
use Filament\Resources\Pages\ListRecords;

class ListSolarSimulations extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = SolarSimulationResource::class;
}
