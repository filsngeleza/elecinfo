<?php

namespace App\Filament\Resources;

use App\Models\Skill;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Référentiel des compétences (M14). */
class SkillResource extends BaseResource
{
    protected static ?string $model = Skill::class;

    protected static ?string $viewPermission = 'hr.view';

    protected static ?string $managePermission = 'hr.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Ressources humaines';

    protected static ?string $navigationLabel = 'Compétences';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-academic-cap';

    protected static ?string $modelLabel = 'compétence';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextInput::make('name')->label('Compétence')->required()->maxLength(190)->unique(ignoreRecord: true),
                TextInput::make('category')->label('Catégorie')->maxLength(40)->datalist(['Électricité', 'Solaire', 'Informatique', 'Réseaux', 'Électronique', 'Automatisme', 'Sécurité', 'Gestion']),
            ])->columns(2),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $query->withCount('employees'))->columns([
            TextColumn::make('name')->label('Compétence')->searchable()->weight('bold'),
            TextColumn::make('category')->label('Catégorie')->placeholder('—')->sortable(),
            TextColumn::make('employees_count')->label('Employés'),
        ])->defaultSort('name')->recordActions([EditAction::make()]);
    }
}
