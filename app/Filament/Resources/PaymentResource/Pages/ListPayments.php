<?php

namespace App\Filament\Resources\PaymentResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\PaymentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPayments extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = PaymentResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouvel encaissement')];
    }
}
