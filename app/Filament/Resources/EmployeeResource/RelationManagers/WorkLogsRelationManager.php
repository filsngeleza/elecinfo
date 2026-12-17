<?php

namespace App\Filament\Resources\EmployeeResource\RelationManagers;

use App\Models\Project;
use App\Models\WorkLog;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Heures déclarées hors interventions (les interventions sont pointées depuis l'application technicien). */
class WorkLogsRelationManager extends RelationManager
{
    protected static string $relationship = 'workLogs';

    protected static ?string $title = 'Heures déclarées';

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
            DatePicker::make('worked_on')->label('Date')->required()->native(false)->default(today(config('elecinfo.timezone'))),
            TextInput::make('hours')->label('Heures')->numeric()->minValue(0.25)->maxValue(16)->required(),
            Select::make('activity')->label('Activité')->options(WorkLog::ACTIVITIES)->required()->default('bureau'),
            Select::make('project_id')->label('Projet')->searchable()->options(fn () => Project::query()->orderByDesc('id')->limit(200)->get()->mapWithKeys(fn ($p) => [$p->id => $p->code.' — '.$p->title])),
            TextInput::make('notes')->label('Notes')->maxLength(190)->columnSpan(2),
        ])->columns(3);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('worked_on')->label('Date')->date('d/m/Y')->sortable(),
            TextColumn::make('hours')->label('Heures'),
            TextColumn::make('activity')->label('Activité')->formatStateUsing(fn ($state) => WorkLog::ACTIVITIES[$state] ?? $state),
            TextColumn::make('project.code')->label('Projet')->placeholder('—'),
            TextColumn::make('notes')->label('Notes')->placeholder('—')->limit(50),
        ])->defaultSort('worked_on', 'desc')
            ->headerActions([CreateAction::make()->label('Déclarer des heures')->mutateDataUsing(fn (array $data) => [...$data, 'created_by' => auth()->id()])])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
