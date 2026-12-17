<?php

namespace App\Filament\Resources\SiteTextResource\Pages;

use App\Filament\Resources\SiteTextResource;
use Filament\Resources\Pages\EditRecord;

class EditSiteText extends EditRecord
{
    protected static string $resource = SiteTextResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        foreach (['fr', 'en'] as $l) {
            $v = trim(strip_tags((string) ($data[$l] ?? '')));
            $data[$l] = $v === '' ? null : $v;
        }
        $data['updated_by'] = auth()->id();

        return $data;
    }

    protected function getRedirectUrl(): ?string
    {
        return static::getResource()::getUrl('index');
    }
}
