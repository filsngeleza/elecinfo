<?php

namespace App\Filament\Resources\DocumentResource\Pages;

use App\Filament\Resources\DocumentResource;
use App\Models\ClientSite;
use App\Services\DocumentService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/** Création via DocumentService : contrôle du fichier, version 1, journal. */
class CreateDocument extends CreateRecord
{
    protected static string $resource = DocumentResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $file = is_array($data['file']) ? Arr::first($data['file']) : $data['file'];
        $siteId = $this->data['client_site_id'] ?? null;
        $attrs = Arr::except($data, ['file', 'client_site_id']);
        if ($siteId && ($site = ClientSite::query()->where('client_id', $attrs['client_id'] ?? 0)->find($siteId))) {
            $attrs['documentable_type'] = $site->getMorphClass();
            $attrs['documentable_id'] = $site->id;
        }

        return app(DocumentService::class)->create($attrs, $file, auth()->user());
    }

    protected function getRedirectUrl(): string
    {
        return DocumentResource::getUrl('view', ['record' => $this->record]);
    }
}
