<?php

namespace App\Filament\Resources;

use App\Models\Client;
use App\Models\ClientSite;
use App\Models\Document;
use App\Models\DocumentFolder;
use App\Services\DocumentService;
use App\Support\DocumentAccess;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** Gestion documentaire (M16) : classement, versions, droits d'accès, verrouillage des documents signés. */
class DocumentResource extends BaseResource
{
    protected static ?string $model = Document::class;

    protected static ?string $viewPermission = 'documents.view';

    protected static ?string $managePermission = 'documents.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Documents';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $modelLabel = 'document';

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?int $navigationSort = 1;

    /** Seuls les documents que l'utilisateur a le droit de consulter sont listés (catégorie et dossier). */
    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();
        $query = parent::getEloquentQuery()->with(['folder.parent', 'client', 'latestVersion']);
        if ($user->hasRole('super_admin')) {
            return $query;
        }
        $hidden = collect(Document::RESTRICTED)->reject(fn ($perm) => $user->can($perm))->keys()->all();
        $blockedFolders = DocumentFolder::query()->with('parent')->get()
            ->filter(fn (DocumentFolder $f) => ($roles = $f->effectiveRoles()) !== null && ! $user->hasAnyRole($roles))->modelKeys();

        return $query->whereNotIn('category', $hidden)
            ->when($blockedFolders, fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereNull('document_folder_id')->orWhereNotIn('document_folder_id', $blockedFolders)));
    }

    public static function canEdit(Model $record): bool
    {
        return DocumentAccess::canManage(auth()->user(), $record);
    }

    public static function canDelete(Model $record): bool
    {
        return DocumentAccess::canManage(auth()->user(), $record) && ! $record->isLocked();
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Classement')->schema([
                TextInput::make('title')->label('Titre')->required()->maxLength(190)->columnSpanFull(),
                Select::make('category')->label('Catégorie')->options(fn () => collect(Document::CATEGORIES)
                    ->reject(fn ($label, $key) => ($perm = Document::RESTRICTED[$key] ?? null) && ! auth()->user()->can($perm)))->required()->live(),
                Select::make('document_folder_id')->label('Dossier')->searchable()
                    ->options(fn () => DocumentFolder::query()->with('parent')->get()->mapWithKeys(fn ($f) => [$f->id => $f->path()])),
                TagsInput::make('tags')->label('Étiquettes')->placeholder('Ajouter une étiquette')->columnSpanFull(),
                Textarea::make('description')->label('Description')->rows(2)->columnSpanFull(),
            ])->columns(2),
            Section::make('Rattachement')->schema([
                Select::make('client_id')->label('Client')->options(fn () => Client::query()->orderBy('name')->pluck('name', 'id'))->searchable()->live(),
                Select::make('client_site_id')->label('Site du client')->dehydrated(false)
                    ->options(fn (Get $get) => ClientSite::query()->where('client_id', $get('client_id'))->pluck('name', 'id'))
                    ->afterStateHydrated(fn ($component, ?Document $record) => $component->state($record?->documentable_type === (new ClientSite)->getMorphClass() ? $record->documentable_id : null))
                    ->visible(fn (Get $get) => filled($get('client_id'))),
                Toggle::make('visible_to_client')->label('Visible par le client dans son espace')
                    ->helperText('Possible pour les certificats, rapports, PV, plans, schémas et fiches techniques rattachés à un client.')
                    ->visible(fn (Get $get) => filled($get('client_id')) && in_array($get('category'), Document::CLIENT_SHAREABLE, true)),
            ])->columns(2),
            Section::make('Fichier')->schema([
                FileUpload::make('file')->label('Fichier')->storeFiles(false)->required()->maxSize(DocumentService::MAX_KB)
                    ->acceptedFileTypes(array_keys(DocumentService::ALLOWED))
                    ->helperText('PDF, image, Word ou Excel, 20 Mo maximum. Le type est vérifié sur le contenu du fichier.'),
            ])->visibleOn('create'),
        ])->columns(1);
    }

    public static function infolist(Schema $schema): Schema
    {
        $tz = config('elecinfo.timezone');

        return $schema->components([
            Section::make()->schema([
                TextEntry::make('title')->label('Titre')->weight('bold')->columnSpan(2),
                TextEntry::make('category')->label('Catégorie')->badge()->formatStateUsing(fn ($state) => Document::CATEGORIES[$state] ?? $state),
                TextEntry::make('locked_at')->label('Statut')->badge()
                    ->state(fn (Document $record) => $record->isLocked() ? 'Verrouillé le '.$record->locked_at->timezone($tz)->format('d/m/Y') : 'Modifiable')
                    ->color(fn (Document $record) => $record->isLocked() ? 'success' : 'gray'),
                TextEntry::make('folder')->label('Dossier')->state(fn (Document $record) => $record->folder?->path())->placeholder('—'),
                TextEntry::make('client.name')->label('Client')->placeholder('—'),
                TextEntry::make('documentable')->label('Rattaché à')->state(fn (Document $record) => self::targetLabel($record))->placeholder('—'),
                TextEntry::make('visible_to_client')->label('Espace client')->formatStateUsing(fn ($state) => $state ? 'Visible' : 'Non partagé'),
                TextEntry::make('tags')->label('Étiquettes')->badge()->placeholder('—')->columnSpan(2),
                TextEntry::make('description')->label('Description')->placeholder('—')->columnSpan(2),
            ])->columns(4),
            Section::make('Versions')->schema([
                RepeatableEntry::make('versions')->hiddenLabel()->schema([
                    TextEntry::make('version')->hiddenLabel()->formatStateUsing(fn ($state) => 'v'.$state)->weight('bold')
                        ->url(fn ($record) => route('documents.download', [$record->document_id, $record->id]))->openUrlInNewTab(),
                    TextEntry::make('original_name')->hiddenLabel()->columnSpan(2),
                    TextEntry::make('size')->hiddenLabel()->state(fn ($record) => $record->humanSize()),
                    TextEntry::make('created_at')->hiddenLabel()->dateTime('d/m/Y H:i', $tz),
                    TextEntry::make('uploader.name')->hiddenLabel()->placeholder('—'),
                    TextEntry::make('note')->hiddenLabel()->placeholder('')->columnSpanFull(),
                ])->columns(6),
            ]),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        $tz = config('elecinfo.timezone');

        return $table->columns([
            TextColumn::make('title')->label('Titre')->weight('bold')
                ->searchable(query: fn (Builder $query, string $search) => $query->search($search))
                ->description(fn (Document $record) => $record->folder?->path()),
            TextColumn::make('category')->label('Catégorie')->badge()->formatStateUsing(fn ($state) => Document::CATEGORIES[$state] ?? $state),
            TextColumn::make('client.name')->label('Client')->placeholder('—'),
            TextColumn::make('current_version')->label('Version')->formatStateUsing(fn ($state) => 'v'.$state),
            IconColumn::make('locked_at')->label('Verrouillé')->boolean()->state(fn (Document $record) => $record->isLocked()),
            TextColumn::make('updated_at')->label('Mis à jour')->dateTime('d/m/Y', $tz)->sortable(),
        ])->defaultSort('updated_at', 'desc')
            ->filters([
                SelectFilter::make('category')->label('Catégorie')->options(Document::CATEGORIES),
                SelectFilter::make('document_folder_id')->label('Dossier')->options(fn () => DocumentFolder::query()->with('parent')->get()->mapWithKeys(fn ($f) => [$f->id => $f->path()])),
                SelectFilter::make('client_id')->label('Client')->relationship('client', 'name')->searchable(),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function targetLabel(Document $record): ?string
    {
        $t = $record->documentable;

        return match (true) {
            $t === null => null,
            $t instanceof ClientSite => 'Site : '.$t->name,
            isset($t->reference) => $t->reference,
            isset($t->code) => $t->code,
            default => class_basename($t).' #'.$t->getKey(),
        };
    }

    public static function workflowActions(): array
    {
        return [
            Action::make('download')->label('Télécharger')->icon('heroicon-o-arrow-down-tray')->color('primary')
                ->url(fn (Document $record) => route('documents.download', $record))->openUrlInNewTab(),
            Action::make('newVersion')->label('Nouvelle version')->icon('heroicon-o-arrow-up-tray')->color('gray')
                ->visible(fn (Document $record) => ! $record->isLocked() && DocumentAccess::canManage(auth()->user(), $record))
                ->schema([
                    FileUpload::make('file')->label('Fichier')->storeFiles(false)->required()->maxSize(DocumentService::MAX_KB)->acceptedFileTypes(array_keys(DocumentService::ALLOWED)),
                    TextInput::make('note')->label('Ce qui change')->maxLength(250),
                ])
                ->action(function (Document $record, array $data) {
                    try {
                        $v = app(DocumentService::class)->addVersion($record, $data['file'], auth()->user(), $data['note'] ?? null);
                        Notification::make()->title('Version '.$v->version.' enregistrée.')->success()->send();
                    } catch (ValidationException $e) {
                        Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();
                    }
                }),
            Action::make('lock')->label('Verrouiller')->icon('heroicon-o-lock-closed')->color('warning')
                ->visible(fn (Document $record) => ! $record->isLocked() && DocumentAccess::canManage(auth()->user(), $record))
                ->requiresConfirmation()
                ->modalDescription('Un document verrouillé (par exemple un PV signé) ne peut plus recevoir de nouvelle version ni être supprimé. Cette action est définitive.')
                ->action(function (Document $record) {
                    app(DocumentService::class)->lock($record, auth()->user());
                    Notification::make()->title('Document verrouillé.')->success()->send();
                }),
        ];
    }
}
