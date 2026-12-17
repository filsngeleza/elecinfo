<?php

namespace App\Filament\Resources\DocumentResource\Pages;

use App\Filament\Resources\DocumentResource;
use App\Models\ClientSite;
use App\Services\Audit;
use App\Services\DocumentService;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

/** Modification des métadonnées (titre, classement, partage). Le fichier change par une nouvelle version. */
class EditDocument extends EditRecord
{
    protected static string $resource = DocumentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->visible(fn () => DocumentResource::canDelete($this->record))
                ->using(fn ($record) => app(DocumentService::class)->delete($record, auth()->user()) ?? true),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $siteId = $this->data['client_site_id'] ?? null;
        $site = $siteId ? ClientSite::query()->where('client_id', $data['client_id'] ?? 0)->find($siteId) : null;
        $siteMorph = (new ClientSite)->getMorphClass();
        if ($site) {
            $data['documentable_type'] = $siteMorph;
            $data['documentable_id'] = $site->id;
        } elseif ($this->record->documentable_type === $siteMorph) {
            $data['documentable_type'] = null;
            $data['documentable_id'] = null;
        }

        return $data;
    }

    protected function afterSave(): void
    {
        Audit::log('document.updated', $this->record, $this->record->getChanges());
    }

    protected function getRedirectUrl(): string
    {
        return DocumentResource::getUrl('view', ['record' => $this->record]);
    }
}
