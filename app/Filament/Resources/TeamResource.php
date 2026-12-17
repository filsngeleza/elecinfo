<?php

namespace App\Filament\Resources;

use App\Models\Employee;
use App\Models\Team;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Équipes (M14), affectables à une intervention ou à un projet. */
class TeamResource extends BaseResource
{
    protected static ?string $model = Team::class;

    protected static ?string $viewPermission = 'hr.planning';

    protected static ?string $managePermission = 'hr.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Ressources humaines';

    protected static ?string $navigationLabel = 'Équipes';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static ?string $modelLabel = 'équipe';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        $employees = fn () => Employee::query()->where('active', true)->orderBy('name')->pluck('name', 'id');

        return $schema->components([
            Section::make()->schema([
                TextInput::make('name')->label('Nom')->required()->maxLength(120),
                Select::make('leader_id')->label('Chef d\'équipe')->options($employees)->searchable(),
                Select::make('employees')->label('Membres')->relationship('employees', 'name', fn ($query) => $query->where('active', true))->multiple()->preload()->columnSpanFull(),
                Toggle::make('active')->label('Active')->default(true),
            ])->columns(2),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $query->with(['leader', 'employees']))->columns([
            TextColumn::make('name')->label('Équipe')->searchable()->weight('bold'),
            TextColumn::make('leader.name')->label('Chef d\'équipe')->placeholder('—'),
            TextColumn::make('employees.name')->label('Membres')->badge(),
            IconColumn::make('active')->label('Active')->boolean(),
        ])->recordActions([EditAction::make()]);
    }
}
