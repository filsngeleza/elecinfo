<?php

namespace App\Filament\Resources\ClientResource\RelationManagers;

use App\Models\Interaction;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Historique des échanges : on ajoute, on ne modifie ni ne supprime (traçabilité). */
class InteractionsRelationManager extends RelationManager
{
    protected static string $relationship = 'interactions';

    protected static ?string $title = 'Historique des échanges';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('type')->label('Type')->options(collect(Interaction::TYPES)->except('web_form'))->required()->default('call'),
            DateTimePicker::make('occurred_at')->label('Date')->default(now())->required()->seconds(false)->timezone(config('elecinfo.timezone'))->native(false),
            TextInput::make('subject')->label('Objet')->required()->maxLength(190)->columnSpanFull(),
            Textarea::make('body')->label('Compte rendu')->rows(4)->columnSpanFull(),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('occurred_at')->label('Date')->dateTime('d/m/Y H:i', config('elecinfo.timezone'))->sortable(),
            TextColumn::make('type')->label('Type')->badge()->formatStateUsing(fn ($state) => Interaction::TYPES[$state] ?? $state),
            TextColumn::make('subject')->label('Objet')->description(fn ($record) => str($record->body)->limit(140))->wrap(),
            TextColumn::make('user.name')->label('Par')->placeholder('Client / site'),
        ])->defaultSort('occurred_at', 'desc')
            ->headerActions([
                CreateAction::make()->label('Ajouter un échange')->visible(fn () => auth()->user()->can('crm.manage'))
                    ->mutateDataUsing(fn (array $data) => [...$data, 'user_id' => auth()->id()]),
            ]);
    }
}
