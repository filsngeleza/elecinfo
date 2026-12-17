<?php

namespace App\Filament\Pages;

use App\Ai\Assist;
use App\Filament\Resources\DocumentResource;
use App\Services\Audit;
use Filament\Pages\Page;
use Livewire\Attributes\Url;

/** Recherche documentaire en langage courant (M19) : résultats limités aux documents que l'utilisateur peut voir, avec la source citée. */
class DocumentSearch extends Page
{
    protected string $view = 'filament.pages.document-search';

    protected static string|\UnitEnum|null $navigationGroup = 'Documents';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-magnifying-glass';

    protected static ?string $navigationLabel = 'Recherche documentaire';

    protected static ?string $title = 'Recherche documentaire';

    protected static ?string $slug = 'documents/recherche';

    protected static ?int $navigationSort = 5;

    #[Url]
    public string $q = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('documents.view') ?? false;
    }

    public function results(): array
    {
        if (mb_strlen(trim($this->q)) < 3) {
            return [];
        }
        $results = app(Assist::class)->searchDocuments(DocumentResource::getEloquentQuery(), $this->q);
        Audit::log('ai.document_search', null, ['query' => mb_substr($this->q, 0, 200), 'results' => count($results)]);

        return $results;
    }
}
