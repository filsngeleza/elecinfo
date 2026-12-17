<?php

namespace App\Filament\Resources;

use App\Models\OutboundMessage;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Journal des messages envoyés au client : e-mail, SMS, WhatsApp, avec statut et motif (M17). */
class OutboundMessageResource extends BaseResource
{
    protected static ?string $model = OutboundMessage::class;

    protected static ?string $viewPermission = 'messaging.view';

    protected static ?string $managePermission = 'messaging.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Communication';

    protected static ?string $navigationLabel = 'Messages envoyés';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-paper-airplane';

    protected static ?string $modelLabel = 'message';

    protected static ?int $navigationSort = 1;

    public const EVENTS = [
        'intervention_received' => 'Demande d\'intervention reçue', 'appointment_reminder' => 'Rappel de rendez-vous', 'order_confirmed' => 'Confirmation de commande',
        'maintenance_due' => 'Maintenance à venir', 'payment_reminder' => 'Relance de facture', 'milestone_reached' => 'Jalon atteint', 'campaign' => 'Campagne',
    ];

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
        return $table->modifyQueryUsing(fn ($query) => $query->with('client'))->columns([
            TextColumn::make('created_at')->label('Date')->dateTime('d/m/Y H:i', config('elecinfo.timezone'))->sortable(),
            TextColumn::make('channel')->label('Canal')->badge()->formatStateUsing(fn ($state) => OutboundMessage::CHANNELS[$state] ?? $state),
            TextColumn::make('event')->label('Événement')->formatStateUsing(fn ($state) => self::EVENTS[$state] ?? $state),
            TextColumn::make('recipient')->label('Destinataire')->searchable(),
            TextColumn::make('client.name')->label('Client')->placeholder('—'),
            TextColumn::make('body')->label('Contenu')->limit(60)->wrap(),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => OutboundMessage::STATUSES[$state] ?? $state)
                ->color(fn ($state) => ['sent' => 'success', 'failed' => 'danger', 'skipped' => 'gray'][$state] ?? 'gray')
                ->description(fn (OutboundMessage $record) => $record->error),
        ])->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('channel')->label('Canal')->options(OutboundMessage::CHANNELS),
                SelectFilter::make('status')->label('Statut')->options(OutboundMessage::STATUSES),
                SelectFilter::make('event')->label('Événement')->options(self::EVENTS),
            ]);
    }
}
