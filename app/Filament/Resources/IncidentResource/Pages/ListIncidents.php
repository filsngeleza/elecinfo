<?php

namespace App\Filament\Resources\IncidentResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\IncidentResource;
use Filament\Resources\Pages\ListRecords;

class ListIncidents extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = IncidentResource::class;
}
