<?php

namespace App\Filament\Resources;

use App\Support\Rbac;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Models\Role;

/** Rôles et permissions (RBAC). Les 17 rôles du cahier des charges sont fournis ; seules leurs permissions se modifient. */
class RoleResource extends BaseResource
{
    protected static ?string $model = Role::class;

    protected static ?string $viewPermission = 'roles.manage';

    protected static ?string $managePermission = 'roles.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Administration';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-lock-closed';

    protected static ?string $modelLabel = 'rôle';

    protected static ?string $navigationLabel = 'Rôles et permissions';

    protected static ?int $navigationSort = 2;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    /** Le super administrateur a toutes les permissions par construction. */
    public static function canEdit(Model $record): bool
    {
        return parent::canEdit($record) && $record->name !== 'super_admin';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextInput::make('label')->label('Rôle')->formatStateUsing(fn ($record) => Rbac::ROLES[$record?->name] ?? $record?->name)->disabled()->dehydrated(false),
                CheckboxList::make('permissions')->label('Permissions')->relationship('permissions', 'name')
                    ->getOptionLabelFromRecordUsing(fn ($record) => Rbac::PERMISSIONS[$record->name] ?? $record->name)
                    ->columns(2)->bulkToggleable(),
            ]),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Rôle')->formatStateUsing(fn ($state) => Rbac::ROLES[$state] ?? $state),
            TextColumn::make('permissions_count')->label('Permissions')->counts('permissions'),
            TextColumn::make('users_count')->label('Utilisateurs')->counts('users'),
        ])->defaultSort('id')->recordActions([EditAction::make()]);
    }
}
