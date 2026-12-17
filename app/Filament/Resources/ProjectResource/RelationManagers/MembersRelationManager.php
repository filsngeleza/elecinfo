<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Filament\Resources\ProjectResource;
use App\Services\ProjectService;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;

/** Affectation des personnes avec charge prévue ; une surcharge (plus de 100 %, tous projets) est signalée. */
class MembersRelationManager extends ProjectRelationManager
{
    protected static string $relationship = 'members';

    protected static ?string $title = 'Équipe';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('user_id')->label('Personne')->options(fn () => ProjectResource::staffOptions())->searchable()->required(),
            TextInput::make('role')->label('Rôle sur le projet')->maxLength(60),
            TextInput::make('allocation')->label('Charge (%)')->numeric()->minValue(1)->maxValue(100)->default(100)->required(),
            DatePicker::make('from_date')->label('Du')->native(false)->required(),
            DatePicker::make('to_date')->label('Au')->native(false)->required()->afterOrEqual('from_date'),
        ])->columns(5);
    }

    private function warnOverload(): void
    {
        foreach (app(ProjectService::class)->overloads($this->getOwnerRecord()) as $o) {
            Notification::make()->title('Surcharge : '.$o['user']->name.' est affecté(e) à '.$o['allocation'].' %')->body('À partir du '.Carbon::parse($o['date'])->format('d/m/Y').', tous projets confondus.')->warning()->send();
        }
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('user.name')->label('Personne'),
            TextColumn::make('role')->label('Rôle')->placeholder('—'),
            TextColumn::make('allocation')->label('Charge')->suffix(' %'),
            TextColumn::make('from_date')->label('Du')->date('d/m/Y'),
            TextColumn::make('to_date')->label('Au')->date('d/m/Y'),
        ])->headerActions([CreateAction::make()->after(fn () => $this->warnOverload())])
            ->recordActions([EditAction::make()->after(fn () => $this->warnOverload()), DeleteAction::make()]);
    }
}
