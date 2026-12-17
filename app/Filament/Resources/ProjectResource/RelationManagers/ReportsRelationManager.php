<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use Filament\Actions\Action;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Rapports périodiques PDF (produits automatiquement à la date prévue, ou à la demande). */
class ReportsRelationManager extends ProjectRelationManager
{
    protected static string $relationship = 'reports';

    protected static ?string $title = 'Rapports';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('period_start')->label('Du')->date('d/m/Y'),
            TextColumn::make('period_end')->label('Au')->date('d/m/Y'),
            IconColumn::make('automatic')->label('Automatique')->boolean(),
            TextColumn::make('created_at')->label('Produit le')->dateTime('d/m/Y H:i', config('elecinfo.timezone')),
        ])->recordActions([
            Action::make('download')->label('PDF')->icon('heroicon-o-arrow-down-tray')->url(fn ($record) => route('projects.reports.download', $record)),
        ]);
    }
}
