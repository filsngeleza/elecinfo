<?php

namespace App\Filament\Resources\MessageTemplateResource\Pages;

use App\Filament\Resources\MessageTemplateResource;
use Filament\Resources\Pages\EditRecord;

class EditMessageTemplate extends EditRecord
{
    protected static string $resource = MessageTemplateResource::class;

    protected function getRedirectUrl(): string
    {
        return MessageTemplateResource::hasPage('view') ? MessageTemplateResource::getUrl('view', ['record' => $this->record]) : MessageTemplateResource::getUrl('index');
    }
}
