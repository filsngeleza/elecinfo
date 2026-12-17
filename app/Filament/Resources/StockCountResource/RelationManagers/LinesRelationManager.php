<?php

namespace App\Filament\Resources\StockCountResource\RelationManagers;

use App\Models\StockCountLine;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Saisie du comptage, ligne par ligne, tant que l'inventaire est ouvert. */
class LinesRelationManager extends RelationManager
{
    protected static string $relationship = 'lines';

    protected static ?string $title = 'Comptage';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()->can('stock.view');
    }

    public function isReadOnly(): bool
    {
        return $this->getOwnerRecord()->status !== 'open' || ! auth()->user()->can('stock.manage');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('counted_qty')->label('Quantité comptée')->numeric()->minValue(0)->required(),
            TextInput::make('note')->label('Explication de l\'écart')->maxLength(190),
        ]);
    }

    public function table(Table $table): Table
    {
        $n = fn ($v) => $v === null ? '—' : num((float) $v, fmod((float) $v, 1) ? 2 : 0, 'fr');

        return $table->modifyQueryUsing(fn (Builder $query) => $query->with('item')->join('stock_items', 'stock_items.id', '=', 'stock_count_lines.stock_item_id')->orderBy('stock_items.name')->select('stock_count_lines.*'))
            ->columns([
                TextColumn::make('item.sku')->label('Référence'),
                TextColumn::make('item.name')->label('Article'),
                TextColumn::make('expected_qty')->label('Attendu')->formatStateUsing($n)->alignEnd(),
                TextColumn::make('counted_qty')->label('Compté')->formatStateUsing($n)->placeholder('À compter')->alignEnd()->weight('bold'),
                TextColumn::make('gap')->label('Écart')->state(fn (StockCountLine $record) => $record->gap())->formatStateUsing(fn ($state) => $state > 0 ? '+'.num($state, 2, 'fr') : num((float) $state, 2, 'fr'))
                    ->color(fn ($state) => $state ? 'danger' : 'success')->placeholder('—')->alignEnd(),
                TextColumn::make('note')->label('Explication')->placeholder('—'),
            ])
            ->filters([Filter::make('todo')->label('À compter')->query(fn (Builder $query) => $query->whereNull('counted_qty'))])
            ->recordActions([EditAction::make()->label('Compter')]);
    }
}
