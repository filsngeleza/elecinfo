<?php

namespace App\Filament\Resources\EmployeeResource\RelationManagers;

use App\Models\Training;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Historique des formations suivies et prévues. */
class TrainingsRelationManager extends RelationManager
{
    protected static string $relationship = 'trainings';

    protected static ?string $title = 'Formations';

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
        return $schema->components([
            TextInput::make('title')->label('Formation')->required()->maxLength(190)->columnSpan(2),
            TextInput::make('provider')->label('Organisme')->maxLength(190),
            DatePicker::make('starts_on')->label('Du')->required()->native(false),
            DatePicker::make('ends_on')->label('Au')->native(false)->afterOrEqual('starts_on'),
            TextInput::make('hours')->label('Durée (heures)')->numeric()->minValue(0),
            Select::make('status')->label('Statut')->options(Training::STATUSES)->default('planned')->required(),
            Select::make('certification_id')->label('Certification obtenue')->placeholder('—')
                ->options(fn () => $this->getOwnerRecord()->credentials()->get()->mapWithKeys(fn ($c) => [$c->id => $c->label()])),
            TextInput::make('notes')->label('Notes')->maxLength(190)->columnSpanFull(),
        ])->columns(3);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->label('Formation')->weight('bold')->description(fn (Training $record) => $record->provider),
            TextColumn::make('starts_on')->label('Du')->date('d/m/Y')->sortable(),
            TextColumn::make('ends_on')->label('Au')->date('d/m/Y')->placeholder('—'),
            TextColumn::make('hours')->label('Heures')->placeholder('—'),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => Training::STATUSES[$state] ?? $state)
                ->color(fn ($state) => ['planned' => 'info', 'completed' => 'success', 'cancelled' => 'gray'][$state] ?? 'gray'),
        ])->defaultSort('starts_on', 'desc')->headerActions([CreateAction::make()->label('Ajouter une formation')])->recordActions([EditAction::make()]);
    }
}
