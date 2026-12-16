<?php

namespace App\Filament\Resources\ClientResource\RelationManagers;

use App\Filament\Resources\QuoteRequestResource;
use App\Models\QuoteRequest;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class QuoteRequestsRelationManager extends RelationManager
{
    protected static string $relationship = 'quoteRequests';

    protected static ?string $title = 'Demandes de devis';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()->can('quote_requests.view');
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('reference')->label('Référence'),
            TextColumn::make('domain')->label('Domaine')->formatStateUsing(fn ($state) => domain_label($state)),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => QuoteRequest::STATUSES[$state] ?? $state),
            TextColumn::make('created_at')->label('Reçue le')->date('d/m/Y'),
        ])->defaultSort('created_at', 'desc')
            ->recordUrl(fn ($record) => QuoteRequestResource::getUrl('view', ['record' => $record]));
    }
}
