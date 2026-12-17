<?php

namespace App\Filament\Resources\RoleResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\RoleResource;
use Filament\Resources\Pages\ListRecords;

class ListRoles extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = RoleResource::class;
}
