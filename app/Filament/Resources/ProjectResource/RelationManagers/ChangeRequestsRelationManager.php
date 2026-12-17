<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Filament\Resources\ProjectResource;
use App\Models\Project;
use App\Models\ProjectChangeRequest;
use App\Services\ProjectService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Demandes de modification : impact coût, prix et délai ; une fois validées par le client, budget et planning sont mis à jour. */
class ChangeRequestsRelationManager extends ProjectRelationManager
{
    protected static string $relationship = 'changeRequests';

    protected static ?string $title = 'Modifications';

    protected static string $permission = 'projects.budget';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('Objet')->required()->maxLength(190)->columnSpan(2),
            Select::make('project_phase_id')->label('Lot concerné')->options(fn () => $this->getOwnerRecord()->phases()->pluck('name', 'id'))->placeholder('Hors lot'),
            Select::make('nature')->label('Nature du coût')->options(Project::NATURES)->default('materiel')->required(),
            TextInput::make('cost_impact')->label('Impact sur le coût')->numeric()->default(0),
            TextInput::make('price_impact')->label('Montant refacturé au client')->numeric()->default(0),
            TextInput::make('delay_days')->label('Impact sur le délai (jours)')->numeric()->integer()->default(0),
            Textarea::make('description')->label('Description')->rows(2)->columnSpanFull(),
        ])->columns(4);
    }

    public function table(Table $table): Table
    {
        $cur = fn () => $this->getOwnerRecord()->currency;
        $svc = fn (): ProjectService => app(ProjectService::class);

        return $table->columns([
            TextColumn::make('reference')->label('Réf.'),
            TextColumn::make('title')->label('Objet')->description(fn ($record) => $record->phase?->name),
            TextColumn::make('cost_impact')->label('Coût')->formatStateUsing(fn ($state) => money($state, $cur(), 'fr')),
            TextColumn::make('price_impact')->label('Refacturé')->formatStateUsing(fn ($state) => money($state, $cur(), 'fr')),
            TextColumn::make('delay_days')->label('Délai')->suffix(' j'),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => ProjectChangeRequest::STATUSES[$state] ?? $state)
                ->color(fn ($state) => ['approved' => 'success', 'rejected' => 'danger'][$state] ?? 'warning')
                ->description(fn ($record) => $record->client_approval_name ? 'Validée par '.$record->client_approval_name : null),
        ])->headerActions([CreateAction::make()->mutateDataUsing(fn (array $data) => $data + ['reference' => $svc()->nextChangeReference($this->getOwnerRecord())])])
            ->recordActions([
                Action::make('approve')->label('Validée par le client')->icon('heroicon-o-check')->color('success')
                    ->visible(fn ($record) => $record->status === 'proposed' && ! $this->isReadOnly())
                    ->modalDescription('Le budget (révision tracée), le montant vendu et la date de fin seront mis à jour.')
                    ->schema([TextInput::make('client')->label('Nom de la personne qui a validé côté client')->required()])
                    ->action(fn ($record, array $data) => ProjectResource::attempt(fn () => $svc()->approveChange($record, $data['client'], auth()->user()), 'Modification appliquée.')),
                Action::make('reject')->label('Refusée')->icon('heroicon-o-x-mark')->color('gray')
                    ->visible(fn ($record) => $record->status === 'proposed' && ! $this->isReadOnly())->requiresConfirmation()
                    ->action(fn ($record) => ProjectResource::attempt(fn () => $svc()->rejectChange($record, auth()->user()), 'Modification refusée.')),
                EditAction::make()->visible(fn ($record) => $record->status === 'proposed'),
            ]);
    }
}
