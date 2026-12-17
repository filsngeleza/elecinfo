<?php

namespace App\Filament\Resources\LeaveRequestResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\LeaveRequestResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListLeaveRequests extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = LeaveRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Demander une absence')];
    }
}
