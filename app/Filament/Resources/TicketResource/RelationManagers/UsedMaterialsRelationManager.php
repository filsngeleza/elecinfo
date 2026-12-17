<?php

namespace App\Filament\Resources\TicketResource\RelationManagers;

use App\Models\TicketMaterial;
use App\Services\TechnicianService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

/** Matériel déclaré par le technicien : un responsable le valide (sortie de stock) ou le refuse. */
class UsedMaterialsRelationManager extends RelationManager
{
    protected static string $relationship = 'usedMaterials';

    protected static ?string $title = 'Matériel déclaré';

    public function isReadOnly(): bool
    {
        return ! auth()->user()->can('tickets.manage');
    }

    public function table(Table $table): Table
    {
        $decide = function (TicketMaterial $record, bool $accept) {
            try {
                app(TechnicianService::class)->validateMaterial($record, auth()->user(), $accept);
                Notification::make()->title($accept ? 'Matériel validé.' : 'Matériel refusé.')->success()->send();
            } catch (ValidationException $e) {
                Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();
            }
        };

        return $table->columns([
            TextColumn::make('description')->label('Désignation'),
            TextColumn::make('quantity')->label('Quantité')->formatStateUsing(fn ($state, $record) => num($state, fmod((float) $state, 1) ? 2 : 0).' '.$record->unit),
            TextColumn::make('declarer.name')->label('Déclaré par')->placeholder('—'),
            TextColumn::make('status')->label('État')->badge()->formatStateUsing(fn ($state) => TicketMaterial::STATUSES[$state] ?? $state)
                ->color(fn ($state) => ['validated' => 'success', 'rejected' => 'danger'][$state] ?? 'warning'),
        ])->recordActions([
            Action::make('validate')->label('Valider')->icon('heroicon-o-check')->color('success')
                ->visible(fn ($record) => $record->status === 'declared' && ! $this->isReadOnly())
                ->requiresConfirmation()->action(fn ($record) => $decide($record, true)),
            Action::make('reject')->label('Refuser')->icon('heroicon-o-x-mark')->color('gray')
                ->visible(fn ($record) => $record->status === 'declared' && ! $this->isReadOnly())
                ->requiresConfirmation()->action(fn ($record) => $decide($record, false)),
        ]);
    }
}
