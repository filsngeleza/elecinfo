<?php

namespace App\Filament\Resources\InvoiceResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\InvoiceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListInvoices extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = InvoiceResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouvelle facture')];
    }

    public function getSubheading(): ?string
    {
        return filled(settings('vat_validated_by')) ? null
            : 'Taux et règles de TVA à faire valider par un expert-comptable en RDC avant la mise en production (Paramètres → Finance).';
    }
}
