<?php

namespace App\Filament\Resources\ExpenseResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\ExpenseResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListExpenses extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = ExpenseResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouvelle dépense')];
    }
}
