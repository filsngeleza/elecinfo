<?php

namespace App\Filament\Resources\EmployeeResource\RelationManagers;

use App\Models\Employee;
use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Compétences de l'employé et niveau. */
class SkillsRelationManager extends RelationManager
{
    protected static string $relationship = 'skills';

    protected static ?string $title = 'Compétences';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()->can('hr.view');
    }

    public function isReadOnly(): bool
    {
        return ! auth()->user()->can('hr.manage');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([Select::make('level')->label('Niveau')->options(Employee::SKILL_LEVELS)->required()]);
    }

    public function table(Table $table): Table
    {
        return $table->recordTitleAttribute('name')->columns([
            TextColumn::make('name')->label('Compétence')->weight('bold'),
            TextColumn::make('category')->label('Catégorie')->placeholder('—'),
            TextColumn::make('level')->label('Niveau')->formatStateUsing(fn ($state) => $state.' · '.(Employee::SKILL_LEVELS[$state] ?? ''))->badge(),
        ])->headerActions([
            AttachAction::make()->label('Ajouter une compétence')->preloadRecordSelect()
                ->schema(fn (AttachAction $action) => [$action->getRecordSelect()->label('Compétence'), Select::make('level')->label('Niveau')->options(Employee::SKILL_LEVELS)->required()->default(2)]),
        ])->recordActions([EditAction::make(), DetachAction::make()->label('Retirer')]);
    }
}
