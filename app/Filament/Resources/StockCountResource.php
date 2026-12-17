<?php

namespace App\Filament\Resources;

use App\Models\StockCount;
use App\Models\StockLocation;
use App\Services\StockCountService;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Inventaires physiques (M07) : comptage par emplacement, écarts validés par une autre personne puis tracés. */
class StockCountResource extends BaseResource
{
    protected static ?string $model = StockCount::class;

    protected static ?string $viewPermission = 'stock.view';

    protected static ?string $managePermission = 'stock.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Stocks';

    protected static ?string $navigationLabel = 'Inventaires';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static ?string $modelLabel = 'inventaire';

    protected static ?int $navigationSort = 3;

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('stock_location_id')->label('Emplacement à inventorier')->options(fn () => StockLocation::options())->required()
                ->helperText('Le stock attendu de chaque article est figé à l\'ouverture ; évitez les mouvements sur cet emplacement pendant le comptage.'),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextEntry::make('reference')->label('Référence')->weight('bold'),
                TextEntry::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => StockCount::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => ['open' => 'warning', 'validated' => 'success', 'cancelled' => 'gray'][$state] ?? 'gray'),
                TextEntry::make('location')->label('Emplacement')->state(fn (StockCount $record) => $record->location->label()),
                TextEntry::make('counter.name')->label('Compté par')->placeholder('—'),
                TextEntry::make('validator.name')->label('Validé par')->placeholder('—')
                    ->formatStateUsing(fn ($state, $record) => $state.' · '.$record->validated_at?->timezone(config('elecinfo.timezone'))->format('d/m/Y H:i')),
                TextEntry::make('gaps')->label('Écarts')->state(fn (StockCount $record) => $record->lines()->whereNotNull('counted_qty')->whereColumn('counted_qty', '!=', 'expected_qty')->count()),
                TextEntry::make('todo')->label('Lignes à compter')->state(fn (StockCount $record) => $record->lines()->whereNull('counted_qty')->count()),
            ])->columns(4),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['location.warehouse', 'counter']))->columns([
            TextColumn::make('reference')->label('Référence')->weight('bold')->searchable(),
            TextColumn::make('location')->label('Emplacement')->state(fn (StockCount $record) => $record->location->label()),
            TextColumn::make('counter.name')->label('Compté par')->placeholder('—'),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => StockCount::STATUSES[$state] ?? $state)
                ->color(fn ($state) => ['open' => 'warning', 'validated' => 'success', 'cancelled' => 'gray'][$state] ?? 'gray'),
            TextColumn::make('created_at')->label('Ouvert le')->date('d/m/Y')->sortable(),
        ])->defaultSort('created_at', 'desc')->recordActions([ViewAction::make()]);
    }

    public static function getRelations(): array
    {
        return [StockCountResource\RelationManagers\LinesRelationManager::class];
    }

    public static function lifecycleActions(): array
    {
        return [
            Action::make('validate')->label('Valider les écarts')->icon('heroicon-o-check-badge')->color('success')
                ->visible(fn (StockCount $record) => $record->status === 'open' && auth()->user()->can('stock.inventory'))
                ->requiresConfirmation()->modalDescription('Chaque écart devient un mouvement d\'ajustement tracé. La validation doit être faite par une autre personne que celle qui a compté.')
                ->action(fn (StockCount $record) => InvoiceResource::run(fn () => app(StockCountService::class)->validate($record, auth()->user()), 'Inventaire validé, ajustements enregistrés.')),
            Action::make('cancel')->label('Abandonner')->icon('heroicon-o-x-circle')->color('gray')
                ->visible(fn (StockCount $record) => $record->status === 'open' && auth()->user()->can('stock.manage'))
                ->requiresConfirmation()
                ->action(fn (StockCount $record) => $record->update(['status' => 'cancelled'])),
        ];
    }
}
