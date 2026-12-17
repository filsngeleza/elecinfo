<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Filament\Resources\DocumentResource;
use App\Filament\Resources\ProjectResource;
use App\Models\ProjectAcceptance;
use App\Models\ProjectReserve;
use App\Services\ProjectService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** PV de réception provisoire et définitive : PV signé archivé (verrouillé), réserves suivies jusqu'à leur levée. */
class AcceptancesRelationManager extends ProjectRelationManager
{
    protected static string $relationship = 'acceptances';

    protected static ?string $title = 'Réception';

    protected static string $permission = 'projects.close';

    public function table(Table $table): Table
    {
        $svc = fn (): ProjectService => app(ProjectService::class);

        return $table->columns([
            TextColumn::make('type')->label('Type')->formatStateUsing(fn ($state) => ProjectAcceptance::TYPES[$state] ?? $state),
            TextColumn::make('accepted_on')->label('Date')->date('d/m/Y'),
            TextColumn::make('client_signatory')->label('Signataire client')->placeholder('—'),
            TextColumn::make('document.title')->label('PV signé')->placeholder('Non joint')
                ->url(fn ($record) => $record->document_id ? DocumentResource::getUrl('view', ['record' => $record->document_id]) : null),
            TextColumn::make('reserves_state')->label('Réserves')->state(function ($record) {
                $all = $record->reserves()->count();
                $open = $record->reserves()->whereNull('lifted_at')->count();

                return $all ? ($open ? $open.' à lever sur '.$all : 'Toutes levées ('.$all.')') : 'Aucune';
            })->color(fn ($record) => $record->reserves()->whereNull('lifted_at')->exists() ? 'warning' : null),
        ])->headerActions([
            Action::make('record')->label('Enregistrer un PV')->icon('heroicon-o-clipboard-document-check')
                ->visible(fn () => ! $this->isReadOnly())
                ->schema([
                    Select::make('type')->label('Type')->options(ProjectAcceptance::TYPES)->required()->default('provisional'),
                    DatePicker::make('accepted_on')->label('Date')->native(false)->required()->default(today()),
                    TextInput::make('client_signatory')->label('Signataire client'),
                    Select::make('document_id')->label('PV signé (document du projet)')->placeholder('—')
                        ->options(fn () => $this->getOwnerRecord()->documents()->where('category', 'pv')->pluck('title', 'id'))
                        ->helperText('Déposez d\'abord le PV signé dans l\'onglet « Documents » (catégorie PV). Il sera verrouillé.'),
                    ProjectResource::reserveRepeater(),
                ])
                ->action(fn (array $data) => ProjectResource::attempt(fn () => $svc()->recordAcceptance($this->getOwnerRecord(), $data['type'], $data, $data['reserves'] ?? [], auth()->user()), 'PV enregistré.')),
        ])->recordActions([
            Action::make('reserves')->label('Réserves')->icon('heroicon-o-list-bullet')->color('gray')
                ->visible(fn ($record) => $record->reserves()->exists())
                ->schema(fn ($record) => [
                    Select::make('lift')->label('Réserves levées')->multiple()
                        ->options($record->reserves()->whereNull('lifted_at')->pluck('description', 'id'))
                        ->helperText($record->reserves()->whereNotNull('lifted_at')->get()->map(fn ($r) => '✓ '.$r->description.' (levée le '.$r->lifted_at->format('d/m/Y').')')->implode(' · ') ?: null)
                        ->disabled($this->isReadOnly()),
                ])
                ->action(function ($record, array $data) use ($svc) {
                    foreach (ProjectReserve::query()->whereIn('id', $data['lift'] ?? [])->where('project_acceptance_id', $record->id)->get() as $r) {
                        $svc()->liftReserve($r, auth()->user());
                    }
                }),
        ]);
    }
}
