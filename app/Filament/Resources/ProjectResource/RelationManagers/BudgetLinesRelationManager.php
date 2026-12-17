<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Filament\Resources\ProjectResource;
use App\Models\Project;
use App\Services\ProjectService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Budget par lot et par nature ; figé à la validation, puis révisions tracées (motif obligatoire). */
class BudgetLinesRelationManager extends ProjectRelationManager
{
    protected static string $relationship = 'budgetLines';

    protected static ?string $title = 'Budget';

    protected static string $permission = 'projects.budget';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()->can('projects.budget') || auth()->user()->can('projects.view_all');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('project_phase_id')->label('Lot')->options(fn () => $this->getOwnerRecord()->phases()->pluck('name', 'id'))->placeholder('Hors lot'),
            Select::make('nature')->label('Nature')->options(Project::NATURES)->required(),
            TextInput::make('label')->label('Libellé')->maxLength(190),
            TextInput::make('amount')->label('Montant')->numeric()->minValue(0)->required()->disabledOn('edit')
                ->helperText(fn () => $this->getOwnerRecord()->isBudgetFrozen() ? 'Budget validé : utilisez « Réviser ».' : null),
        ])->columns(4);
    }

    public function table(Table $table): Table
    {
        $frozen = fn () => $this->getOwnerRecord()->isBudgetFrozen();
        $cur = fn () => $this->getOwnerRecord()->currency;

        return $table->columns([
            TextColumn::make('phase.name')->label('Lot')->placeholder('Hors lot'),
            TextColumn::make('nature')->label('Nature')->formatStateUsing(fn ($state) => Project::NATURES[$state] ?? $state),
            TextColumn::make('label')->label('Libellé')->placeholder('—'),
            TextColumn::make('initial_amount')->label('Initial')->formatStateUsing(fn ($state) => money($state, $cur(), 'fr')),
            TextColumn::make('amount')->label('Révisé')->formatStateUsing(fn ($state) => money($state, $cur(), 'fr'))
                ->description(fn ($record) => ($n = $record->revisions()->count()) ? $n.' révision(s)' : null),
        ])->headerActions([CreateAction::make()->visible(fn () => ! $frozen())])
            ->recordActions([
                Action::make('revise')->label('Réviser')->icon('heroicon-o-pencil-square')
                    ->visible(fn () => $frozen() && ! $this->isReadOnly())
                    ->schema([
                        TextInput::make('amount')->label('Nouveau montant')->numeric()->minValue(0)->required(),
                        Textarea::make('reason')->label('Motif')->required()->rows(2),
                    ])
                    ->action(fn ($record, array $data) => ProjectResource::attempt(fn () => app(ProjectService::class)->reviseBudgetLine($record, (float) $data['amount'], $data['reason'], auth()->user()), 'Budget révisé.')),
                Action::make('history')->label('Historique')->icon('heroicon-o-clock')->color('gray')
                    ->visible(fn ($record) => $record->revisions()->exists())
                    ->modalSubmitAction(false)
                    ->modalContent(fn ($record) => view('filament.projects.revisions', ['line' => $record, 'currency' => $cur()])),
                EditAction::make()->visible(fn () => ! $frozen()),
                DeleteAction::make()->visible(fn () => ! $frozen()),
            ]);
    }
}
