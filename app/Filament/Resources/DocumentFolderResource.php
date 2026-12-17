<?php

namespace App\Filament\Resources;

use App\Models\DocumentFolder;
use App\Support\Rbac;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Arborescence documentaire (M16) : dossiers, rôles autorisés, dossiers sensibles. */
class DocumentFolderResource extends BaseResource
{
    protected static ?string $model = DocumentFolder::class;

    protected static ?string $viewPermission = 'documents.manage';

    protected static ?string $managePermission = 'documents.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Documents';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-folder';

    protected static ?string $modelLabel = 'dossier';

    protected static ?string $pluralModelLabel = 'dossiers';

    protected static ?int $navigationSort = 2;

    public static function canDelete(Model $record): bool
    {
        return parent::canDelete($record) && ! $record->documents()->exists() && ! $record->children()->exists();
    }

    public static function form(Schema $schema): Schema
    {
        $staffRoles = array_diff_key(Rbac::ROLES, array_flip([...Rbac::EXTERNAL_ROLES, 'super_admin']));

        return $schema->components([
            TextInput::make('name')->label('Nom')->required()->maxLength(120),
            Select::make('parent_id')->label('Dossier parent')->searchable()
                ->options(fn (?DocumentFolder $record) => DocumentFolder::query()->when($record, fn ($q) => $q->whereKeyNot($record->id))->get()->mapWithKeys(fn ($f) => [$f->id => $f->path()])),
            Select::make('allowed_roles')->label('Rôles autorisés')->multiple()->options($staffRoles)
                ->helperText('Laisser vide : tout le personnel autorisé à consulter les documents. Les restrictions des dossiers parents s\'appliquent aussi.'),
            Toggle::make('sensitive')->label('Dossier sensible (chaque consultation est journalisée)'),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Dossier')->state(fn (DocumentFolder $record) => $record->path())->searchable(['name']),
            TextColumn::make('allowed_roles')->label('Rôles autorisés')->formatStateUsing(fn ($state) => Rbac::ROLES[$state] ?? $state)->badge()->placeholder('Tout le personnel'),
            IconColumn::make('sensitive')->label('Sensible')->boolean(),
            TextColumn::make('documents_count')->label('Documents')->counts('documents'),
        ])->defaultSort('name')->recordActions([EditAction::make()]);
    }
}
