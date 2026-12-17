<?php

namespace App\Filament\Resources\EquipmentResource\RelationManagers;

use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Échéances de maintenance préventive de l'équipement, une par plan applicable. */
class PlanStatesRelationManager extends EquipmentRelationManager
{
    protected static string $relationship = 'planStates';

    protected static ?string $title = 'Maintenance préventive';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            DatePicker::make('next_due_on')->label('Prochaine visite')->native(false)->required(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $query->with('plan'))->columns([
            TextColumn::make('plan.name')->label('Plan'),
            TextColumn::make('plan.interval_days')->label('Fréquence')->formatStateUsing(fn ($state) => 'tous les '.$state.' jours'),
            TextColumn::make('last_done_on')->label('Dernière visite')->date('d/m/Y')->placeholder('—'),
            TextColumn::make('next_due_on')->label('Prochaine visite')->date('d/m/Y')
                ->color(fn ($record) => $record->next_due_on->isPast() ? 'danger' : null),
        ])->recordActions([EditAction::make()->label('Décaler')]);
    }
}
