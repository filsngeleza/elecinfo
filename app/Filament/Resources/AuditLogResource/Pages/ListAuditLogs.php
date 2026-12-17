<?php

namespace App\Filament\Resources\AuditLogResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\AuditLogResource;
use Filament\Resources\Pages\ListRecords;

class ListAuditLogs extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = AuditLogResource::class;
}
