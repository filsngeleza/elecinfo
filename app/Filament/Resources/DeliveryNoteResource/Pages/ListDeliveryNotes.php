<?php

namespace App\Filament\Resources\DeliveryNoteResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\DeliveryNoteResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListDeliveryNotes extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = DeliveryNoteResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouveau bon de livraison')];
    }
}
