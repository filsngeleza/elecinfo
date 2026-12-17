<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Models\Project;
use App\Models\ProjectExpense;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Dépenses réelles (achats, heures, sorties de stock) rattachées au projet et à un lot. */
class ExpensesRelationManager extends ProjectRelationManager
{
    protected static string $relationship = 'expenses';

    protected static ?string $title = 'Dépenses';

    protected static string $permission = 'projects.budget';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()->can('projects.budget') || auth()->user()->can('projects.view_all');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('label')->label('Libellé')->required()->maxLength(190)->columnSpan(2),
            Select::make('project_phase_id')->label('Lot')->options(fn () => $this->getOwnerRecord()->phases()->pluck('name', 'id'))->placeholder('Hors lot'),
            Select::make('nature')->label('Nature')->options(Project::NATURES)->required(),
            Select::make('source')->label('Origine')->options(ProjectExpense::SOURCES)->default('achat')->required(),
            TextInput::make('amount')->label('Montant')->numeric()->minValue(0)->required(),
            DatePicker::make('spent_on')->label('Date')->native(false)->required()->default(today()),
        ])->columns(4);
    }

    public function table(Table $table): Table
    {
        $cur = fn () => $this->getOwnerRecord()->currency;

        return $table->columns([
            TextColumn::make('spent_on')->label('Date')->date('d/m/Y')->sortable(),
            TextColumn::make('label')->label('Libellé')->searchable(),
            TextColumn::make('phase.name')->label('Lot')->placeholder('Hors lot'),
            TextColumn::make('nature')->label('Nature')->formatStateUsing(fn ($state) => Project::NATURES[$state] ?? $state),
            TextColumn::make('source')->label('Origine')->formatStateUsing(fn ($state) => ProjectExpense::SOURCES[$state] ?? $state),
            TextColumn::make('amount')->label('Montant')->formatStateUsing(fn ($state) => money($state, $cur(), 'fr')),
        ])->defaultSort('spent_on', 'desc')
            ->headerActions([CreateAction::make()->mutateDataUsing(fn (array $data) => $data + ['user_id' => auth()->id()])])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
