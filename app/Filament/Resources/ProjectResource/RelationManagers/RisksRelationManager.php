<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Filament\Resources\ProjectResource;
use App\Models\ProjectRisk;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Registre des risques : probabilité × impact (1 à 5) ; criticité 12 et plus = risque élevé, affiché au tableau de bord. */
class RisksRelationManager extends ProjectRelationManager
{
    protected static string $relationship = 'risks';

    protected static ?string $title = 'Risques';

    public function form(Schema $schema): Schema
    {
        $scale = [1 => '1 · très faible', 2 => '2 · faible', 3 => '3 · moyen', 4 => '4 · fort', 5 => '5 · très fort'];

        return $schema->components([
            TextInput::make('title')->label('Risque')->required()->maxLength(190)->columnSpan(2),
            Select::make('probability')->label('Probabilité')->options($scale)->required(),
            Select::make('impact')->label('Impact')->options($scale)->required(),
            Select::make('owner_id')->label('Responsable')->options(fn () => ProjectResource::staffOptions())->searchable(),
            Select::make('status')->label('Statut')->options(ProjectRisk::STATUSES)->default('open')->required(),
            Textarea::make('response_plan')->label('Plan de réponse')->rows(2)->columnSpanFull(),
        ])->columns(4);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->label('Risque')->description(fn ($record) => $record->response_plan),
            TextColumn::make('score')->label('Criticité')->badge()->state(fn ($record) => $record->score())
                ->color(fn ($record) => $record->isHigh() ? 'danger' : ($record->score() >= 6 ? 'warning' : 'gray')),
            TextColumn::make('owner.name')->label('Responsable')->placeholder('—'),
            TextColumn::make('status')->label('Statut')->formatStateUsing(fn ($state) => ProjectRisk::STATUSES[$state] ?? $state),
        ])->headerActions([CreateAction::make()])->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
