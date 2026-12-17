<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Filament\Resources\DocumentResource;
use App\Models\Document;
use App\Services\DocumentService;
use App\Support\DocumentAccess;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Arr;

/** Documents du projet (plans, schémas, PV…) gérés par M16 ; ils héritent des droits du projet. */
class DocumentsRelationManager extends ProjectRelationManager
{
    protected static string $relationship = 'documents';

    protected static ?string $title = 'Documents';

    public function isReadOnly(): bool
    {
        return $this->getOwnerRecord()->isClosed() || ! auth()->user()->can('documents.manage');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('latestVersion'))
            ->columns([
                TextColumn::make('title')->label('Document')->searchable()
                    ->url(fn ($record) => DocumentResource::canView($record) ? DocumentResource::getUrl('view', ['record' => $record]) : null),
                TextColumn::make('category')->label('Catégorie')->formatStateUsing(fn ($state) => Document::CATEGORIES[$state] ?? $state),
                TextColumn::make('current_version')->label('Version')->prefix('v'),
                IconColumn::make('locked_at')->label('Verrouillé')->boolean()->state(fn ($record) => $record->isLocked()),
            ])
            ->headerActions([
                Action::make('upload')->label('Déposer un document')->icon('heroicon-o-arrow-up-tray')
                    ->visible(fn () => ! $this->isReadOnly())
                    ->schema([
                        TextInput::make('title')->label('Titre')->required()->maxLength(190),
                        Select::make('category')->label('Catégorie')->options(Document::CATEGORIES)->required(),
                        FileUpload::make('file')->label('Fichier')->required()->storeFiles(false)->maxSize(DocumentService::MAX_KB),
                    ])
                    ->action(function (array $data) {
                        $p = $this->getOwnerRecord();
                        $file = is_array($data['file']) ? Arr::first($data['file']) : $data['file'];
                        app(DocumentService::class)->create([
                            'title' => $data['title'], 'category' => $data['category'], 'client_id' => $p->client_id,
                            'documentable_type' => $p->getMorphClass(), 'documentable_id' => $p->id,
                        ], $file, auth()->user());
                    }),
            ])
            ->recordActions([
                Action::make('download')->label('Télécharger')->icon('heroicon-o-arrow-down-tray')->color('gray')
                    ->visible(fn ($record) => DocumentAccess::canView(auth()->user(), $record))
                    ->url(fn ($record) => route('documents.download', $record)),
            ]);
    }
}
