<?php

namespace App\Filament\Resources\NewsletterSubscriberResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\NewsletterSubscriberResource;
use Filament\Resources\Pages\ListRecords;

class ListNewsletterSubscribers extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = NewsletterSubscriberResource::class;
}
