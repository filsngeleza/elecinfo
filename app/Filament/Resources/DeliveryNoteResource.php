<?php

namespace App\Filament\Resources;

use App\Models\Client;
use App\Models\DeliveryNote;
use App\Models\Invoice;
use App\Models\Quote;
use App\Services\DeliveryNoteService;
use App\Services\InvoicePdf;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Bons de livraison au modèle ELECINFO, liés à la commande et à la facture (M08). */
class DeliveryNoteResource extends BaseResource
{
    protected static ?string $model = DeliveryNote::class;

    protected static ?string $viewPermission = 'finance.view';

    protected static ?string $managePermission = 'finance.invoice';

    protected static string|\UnitEnum|null $navigationGroup = 'Finance';

    protected static ?string $navigationLabel = 'Bons de livraison';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-truck';

    protected static ?string $modelLabel = 'bon de livraison';

    protected static ?string $pluralModelLabel = 'bons de livraison';

    protected static ?int $navigationSort = 4;

    public static function canEdit(Model $record): bool
    {
        return parent::canEdit($record) && $record->status === 'draft';
    }

    public static function canDelete(Model $record): bool
    {
        return parent::canDelete($record) && $record->status === 'draft';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                Select::make('client_id')->label('Client')->options(fn () => Client::query()->orderBy('name')->pluck('name', 'id'))->searchable()->required(),
                Select::make('quote_id')->label('Commande (devis accepté)')->searchable()
                    ->options(fn () => Quote::query()->whereIn('status', ['accepted', 'converted'])->with('client')->orderByDesc('id')->limit(200)->get()->mapWithKeys(fn ($q) => [$q->id => $q->displayNumber().' — '.$q->client->name])),
                TextInput::make('order_reference')->label('Ou bon de commande du client')->maxLength(60),
                Select::make('invoice_id')->label('Facture')->searchable()
                    ->options(fn () => Invoice::query()->where('type', 'final')->whereNotNull('number')->orderByDesc('id')->limit(200)->pluck('number', 'id')),
                TextInput::make('delivery_address')->label('Lieu de livraison')->maxLength(190)->columnSpan(2),
            ])->columns(2),
            Section::make('Articles livrés')->schema([
                Repeater::make('items')->relationship()->hiddenLabel()->orderColumn('position')->defaultItems(1)->minItems(1)->schema([
                    TextInput::make('description')->label('Désignation')->required()->maxLength(190)->columnSpan(3),
                    TextInput::make('quantity')->label('Qté')->numeric()->minValue(0.01)->default(1)->required(),
                    TextInput::make('unit')->label('Unité')->default('u')->maxLength(20),
                ])->columns(5),
            ]),
            Textarea::make('notes')->label('Remarques')->rows(2),
        ])->columns(1);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextEntry::make('number')->label('Numéro')->state(fn (DeliveryNote $record) => $record->displayNumber())->weight('bold'),
                TextEntry::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => DeliveryNote::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => ['issued' => 'info', 'delivered' => 'success'][$state] ?? 'gray'),
                TextEntry::make('client.name')->label('Client'),
                TextEntry::make('quote.number')->label('Commande')->placeholder('—')->state(fn ($record) => $record->quote?->displayNumber() ?? $record->order_reference)
                    ->url(fn ($record) => $record->quote_id ? QuoteResource::getUrl('view', ['record' => $record->quote_id]) : null),
                TextEntry::make('invoice.number')->label('Facture')->placeholder('—')->url(fn ($record) => $record->invoice_id ? InvoiceResource::getUrl('view', ['record' => $record->invoice_id]) : null),
                TextEntry::make('delivery_address')->label('Lieu')->placeholder('—'),
                TextEntry::make('delivered_on')->label('Livré le')->date('d/m/Y')->placeholder('—'),
                TextEntry::make('received_by')->label('Réceptionné par')->placeholder('—'),
            ])->columns(4),
            Section::make('Articles')->schema([
                RepeatableEntry::make('items')->hiddenLabel()->schema([
                    TextEntry::make('description')->label('Désignation')->columnSpan(3),
                    TextEntry::make('quantity')->label('Qté')->formatStateUsing(fn ($state, $record) => num($state, fmod((float) $state, 1) ? 2 : 0).' '.$record->unit),
                ])->columns(4),
            ]),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['client', 'quote', 'invoice']))->columns([
            TextColumn::make('number')->label('Numéro')->state(fn (DeliveryNote $record) => $record->displayNumber())->searchable(['number', 'order_reference']),
            TextColumn::make('client.name')->label('Client')->searchable(),
            TextColumn::make('quote.number')->label('Commande')->state(fn ($record) => $record->quote?->displayNumber() ?? $record->order_reference)->placeholder('—'),
            TextColumn::make('invoice.number')->label('Facture')->placeholder('—'),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => DeliveryNote::STATUSES[$state] ?? $state)
                ->color(fn ($state) => ['issued' => 'info', 'delivered' => 'success'][$state] ?? 'gray'),
            TextColumn::make('delivered_on')->label('Livré le')->date('d/m/Y')->placeholder('—'),
        ])->defaultSort('id', 'desc')
            ->filters([SelectFilter::make('status')->label('Statut')->options(DeliveryNote::STATUSES)])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function lifecycleActions(): array
    {
        $svc = fn (): DeliveryNoteService => app(DeliveryNoteService::class);

        return [
            EditAction::make(),
            Action::make('issue')->label('Émettre')->icon('heroicon-o-check-badge')->color('primary')
                ->visible(fn (DeliveryNote $record) => $record->status === 'draft' && auth()->user()->can('finance.invoice'))
                ->requiresConfirmation()
                ->action(fn (DeliveryNote $record) => InvoiceResource::run(fn () => $svc()->issue($record, auth()->user()), 'Bon de livraison émis.')),
            Action::make('delivered')->label('Marquer livré')->icon('heroicon-o-truck')->color('success')
                ->visible(fn (DeliveryNote $record) => $record->status === 'issued' && auth()->user()->can('finance.invoice'))
                ->schema([
                    TextInput::make('received_by')->label('Réceptionné par')->required()->maxLength(190),
                    DatePicker::make('delivered_on')->label('Date de livraison')->native(false)->default(today(config('elecinfo.timezone')))->required(),
                ])
                ->action(fn (DeliveryNote $record, array $data) => InvoiceResource::run(fn () => $svc()->markDelivered($record, $data['received_by'], $data['delivered_on'], auth()->user()), 'Livraison enregistrée.')),
            Action::make('pdf')->label('PDF')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->action(function (DeliveryNote $record) {
                    $pdf = app(InvoicePdf::class);

                    return response()->streamDownload(fn () => print ($pdf->renderDeliveryNote($record)), $pdf->deliveryNoteFilename($record), ['Content-Type' => 'application/pdf']);
                }),
        ];
    }
}
