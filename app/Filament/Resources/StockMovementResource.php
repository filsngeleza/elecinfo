<?php

namespace App\Filament\Resources;

use App\Models\StockLocation;
use App\Models\StockMovement;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Journal des mouvements de stock (M07) : motif, auteur, document lié ; lecture seule. */
class StockMovementResource extends BaseResource
{
    protected static ?string $model = StockMovement::class;

    protected static ?string $viewPermission = 'stock.view';

    protected static string|\UnitEnum|null $navigationGroup = 'Stocks';

    protected static ?string $navigationLabel = 'Mouvements';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrows-up-down';

    protected static ?string $modelLabel = 'mouvement';

    protected static ?int $navigationSort = 2;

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
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['item', 'location.warehouse', 'user', 'source']))->columns([
            TextColumn::make('moved_at')->label('Date')->dateTime('d/m/Y H:i', config('elecinfo.timezone'))->sortable(),
            TextColumn::make('item.sku')->label('Article')->description(fn (StockMovement $record) => $record->item->name)->searchable()
                ->url(fn (StockMovement $record) => StockItemResource::getUrl('view', ['record' => $record->stock_item_id])),
            TextColumn::make('direction')->label('Sens')->badge()->formatStateUsing(fn ($state) => $state === 'in' ? 'Entrée' : 'Sortie')->color(fn ($state) => $state === 'in' ? 'success' : 'danger'),
            TextColumn::make('quantity')->label('Qté')->formatStateUsing(fn ($state, $record) => num((float) $state, fmod((float) $state, 1) ? 2 : 0, 'fr').' '.$record->item->unit)->alignEnd(),
            TextColumn::make('location')->label('Emplacement')->state(fn (StockMovement $record) => $record->location->label()),
            TextColumn::make('reason')->label('Motif')->formatStateUsing(fn ($state) => StockMovement::REASONS[$state] ?? $state)->description(fn (StockMovement $record) => $record->sourceLabel()),
            TextColumn::make('user.name')->label('Par')->placeholder('Automatique'),
            TextColumn::make('notes')->label('Note')->limit(40)->placeholder('—')->toggleable(),
        ])->defaultSort('moved_at', 'desc')
            ->filters([
                SelectFilter::make('reason')->label('Motif')->options(StockMovement::REASONS),
                SelectFilter::make('direction')->label('Sens')->options(['in' => 'Entrées', 'out' => 'Sorties']),
                SelectFilter::make('stock_location_id')->label('Emplacement')->options(fn () => StockLocation::options()),
                Filter::make('period')->schema([
                    DatePicker::make('from')->label('Du')->native(false),
                    DatePicker::make('to')->label('Au')->native(false),
                ])->query(fn (Builder $query, array $data) => $query
                    ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('moved_at', '>=', $d))
                    ->when($data['to'] ?? null, fn ($q, $d) => $q->whereDate('moved_at', '<=', $d))),
            ]);
    }
}
