<?php

namespace App\Filament\Resources;

use App\Models\PurchaseRequest;
use App\Models\SourcingRequest;
use App\Services\SupplierService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Consultations (M15) : plusieurs offres pour un même besoin, comparées sur le prix, le délai et la garantie. */
class SourcingRequestResource extends BaseResource
{
    protected static ?string $model = SourcingRequest::class;

    protected static ?string $viewPermission = 'stock.view';

    protected static ?string $managePermission = 'purchases.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Achats';

    protected static ?string $navigationLabel = 'Comparaison d\'offres';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-scale';

    protected static ?string $modelLabel = 'consultation';

    protected static ?int $navigationSort = 4;

    public static function canEdit(Model $record): bool
    {
        return $record->status === 'open' && parent::canEdit($record);
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextInput::make('title')->label('Besoin')->required()->maxLength(190),
                Select::make('purchase_request_id')->label('Demande d\'achat liée')->searchable()
                    ->options(fn () => PurchaseRequest::query()->whereIn('status', ['submitted', 'approved'])->orderByDesc('id')->get()->mapWithKeys(fn ($r) => [$r->id => $r->reference.' — '.$r->reason])),
                Textarea::make('need')->label('Description du besoin (quantités, caractéristiques attendues)')->rows(3)->columnSpanFull(),
            ])->columns(2),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextEntry::make('reference')->label('Référence')->weight('bold'),
                TextEntry::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => SourcingRequest::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => ['open' => 'warning', 'decided' => 'success', 'cancelled' => 'gray'][$state] ?? 'gray'),
                TextEntry::make('purchaseRequest.reference')->label('Demande d\'achat')->placeholder('—'),
                TextEntry::make('decider.name')->label('Décision')->placeholder('—')
                    ->formatStateUsing(fn ($state, $record) => $state.' · '.$record->decided_at?->timezone(config('elecinfo.timezone'))->format('d/m/Y').($record->decision_note ? ' · '.$record->decision_note : '')),
                TextEntry::make('need')->label('Besoin')->placeholder('—')->columnSpanFull(),
            ])->columns(4),
            Section::make('Tableau comparatif')->schema([
                View::make('filament.sourcing-compare')->viewData(fn (SourcingRequest $record) => ['rows' => app(SupplierService::class)->compare($record), 'selected' => $record->selected_offer_id]),
            ]),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->withCount('offers'))->columns([
            TextColumn::make('reference')->label('Référence')->weight('bold')->searchable(),
            TextColumn::make('title')->label('Besoin')->searchable(),
            TextColumn::make('offers_count')->label('Offres'),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => SourcingRequest::STATUSES[$state] ?? $state)
                ->color(fn ($state) => ['open' => 'warning', 'decided' => 'success', 'cancelled' => 'gray'][$state] ?? 'gray'),
            TextColumn::make('created_at')->label('Créée le')->date('d/m/Y')->sortable(),
        ])->defaultSort('created_at', 'desc')
            ->filters([SelectFilter::make('status')->label('Statut')->options(SourcingRequest::STATUSES)])
            ->recordActions([ViewAction::make()]);
    }

    public static function getRelations(): array
    {
        return [SourcingRequestResource\RelationManagers\OffersRelationManager::class];
    }

    public static function lifecycleActions(): array
    {
        return [
            EditAction::make(),
            Action::make('select')->label('Retenir une offre')->icon('heroicon-o-check-badge')->color('success')
                ->visible(fn (SourcingRequest $record) => $record->status === 'open' && auth()->user()->can('purchases.manage'))
                ->schema(fn (SourcingRequest $record) => [
                    Select::make('offer_id')->label('Offre')->required()
                        ->options($record->offers()->with('supplier')->get()->mapWithKeys(fn ($o) => [$o->id => $o->supplier->name.' — '.money((float) $o->amount, $o->currency, 'fr')])),
                    Textarea::make('note')->label('Justification')->rows(2)->helperText('Obligatoire si l\'offre retenue n\'est pas la moins chère.'),
                ])
                ->action(fn (SourcingRequest $record, array $data) => InvoiceResource::run(fn () => app(SupplierService::class)->selectOffer($record, $record->offers()->findOrFail($data['offer_id']), auth()->user(), $data['note'] ?? null), 'Offre retenue.')),
            Action::make('cancel')->label('Abandonner')->icon('heroicon-o-x-circle')->color('gray')
                ->visible(fn (SourcingRequest $record) => $record->status === 'open' && auth()->user()->can('purchases.manage'))
                ->requiresConfirmation()->action(fn (SourcingRequest $record) => $record->update(['status' => 'cancelled'])),
        ];
    }
}
