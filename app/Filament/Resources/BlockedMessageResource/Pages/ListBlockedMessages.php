<?php

namespace App\Filament\Resources\BlockedMessageResource\Pages;

use App\Filament\Resources\BlockedMessageResource;
use Filament\Resources\Pages\ListRecords;

class ListBlockedMessages extends ListRecords
{
    protected static string $resource = BlockedMessageResource::class;

    protected ?string $subheading = 'Messages du formulaire de contact mis de côté par le filtre anti-spam. Ils sont supprimés après 90 jours.';
}
