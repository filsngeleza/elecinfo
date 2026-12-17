<?php

namespace App\Filament\Resources\SupplierResource\RelationManagers;

use App\Filament\Resources\PurchaseOrderResource;
use App\Models\PurchaseOrder;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Historique des commandes passées au fournisseur, délai promis et délai réel. */
class PurchaseOrdersRelationManager extends RelationManager
{
    protected static string $relationship = 'purchaseOrders';

    protected static ?string $title = 'Commandes';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()->can('stock.view');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        $tz = config('elecinfo.timezone');

        return $table->columns([
            TextColumn::make('number')->label('Numéro')->placeholder('Brouillon')->weight('bold')
                ->url(fn (PurchaseOrder $record) => PurchaseOrderResource::getUrl('view', ['record' => $record])),
            TextColumn::make('issued_at')->label('Émis le')->date('d/m/Y')->placeholder('—'),
            TextColumn::make('total')->label('Total')->formatStateUsing(fn ($state, $record) => money((float) $state, $record->currency, 'fr'))->alignEnd(),
            TextColumn::make('expected_on')->label('Promis le')->date('d/m/Y')->placeholder('—'),
            TextColumn::make('received_at')->label('Reçu le')->date('d/m/Y')->placeholder('—')
                ->color(fn (PurchaseOrder $record) => $record->received_at && $record->expected_on ? ($record->received_at->timezone($tz)->startOfDay()->lte($record->expected_on) ? 'success' : 'danger') : null)
                ->description(fn (PurchaseOrder $record) => $record->received_at && $record->expected_on ? ($record->received_at->timezone($tz)->startOfDay()->lte($record->expected_on) ? 'À l\'heure' : 'En retard') : null),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => PurchaseOrder::STATUSES[$state] ?? $state)
                ->color(fn ($state) => PurchaseOrderResource::STATUS_COLORS[$state] ?? 'gray'),
        ])->defaultSort('created_at', 'desc');
    }
}
