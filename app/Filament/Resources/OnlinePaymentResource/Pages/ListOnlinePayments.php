<?php

namespace App\Filament\Resources\OnlinePaymentResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\OnlinePaymentResource;
use App\Payments\GatewayManager;
use Filament\Resources\Pages\ListRecords;

class ListOnlinePayments extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = OnlinePaymentResource::class;

    public function getSubheading(): ?string
    {
        return app(GatewayManager::class)->enabled()
            ? 'Paiement en ligne actif : prestataire « '.config('payments.gateway').' ».'
            : 'Paiement en ligne désactivé : aucun prestataire n\'est souscrit. Les clients voient les instructions de virement, de mobile money et d\'espèces.';
    }
}
