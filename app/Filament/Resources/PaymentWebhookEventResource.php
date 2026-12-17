<?php

namespace App\Filament\Resources;

use App\Models\PaymentWebhookEvent;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Journal des notifications reçues des prestataires de paiement, y compris les rejetées. */
class PaymentWebhookEventResource extends BaseResource
{
    protected static ?string $model = PaymentWebhookEvent::class;

    protected static ?string $viewPermission = 'finance.refunds';

    protected static string|\UnitEnum|null $navigationGroup = 'Finance';

    protected static ?string $navigationLabel = 'Notifications de paiement';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-signal';

    protected static ?string $modelLabel = 'notification de paiement';

    protected static ?string $pluralModelLabel = 'notifications de paiement';

    protected static ?int $navigationSort = 8;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('created_at')->label('Reçue le')->dateTime('d/m/Y H:i:s', config('elecinfo.timezone'))->sortable(),
            TextColumn::make('gateway')->label('Prestataire'),
            IconColumn::make('signature_valid')->label('Signature')->boolean(),
            TextColumn::make('result')->label('Résultat')->badge()->formatStateUsing(fn ($state) => PaymentWebhookEvent::RESULTS[$state] ?? $state)
                ->color(fn ($state) => ['processed' => 'success', 'rejected' => 'danger', 'duplicate' => 'gray'][$state] ?? 'warning'),
            TextColumn::make('event_id')->label('Identifiant')->placeholder('—'),
            TextColumn::make('ip')->label('Adresse IP')->toggleable(),
        ])->defaultSort('created_at', 'desc')
            ->filters([TernaryFilter::make('signature_valid')->label('Signature valide'), SelectFilter::make('result')->label('Résultat')->options(PaymentWebhookEvent::RESULTS)]);
    }
}
