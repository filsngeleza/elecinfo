<?php

namespace App\Filament\Resources\OnlinePaymentResource\Pages;

use App\Filament\Resources\OnlinePaymentResource;
use Filament\Resources\Pages\ViewRecord;

class ViewOnlinePayment extends ViewRecord
{
    protected static string $resource = OnlinePaymentResource::class;

    protected function getHeaderActions(): array
    {
        return [OnlinePaymentResource::refundAction()];
    }
}
