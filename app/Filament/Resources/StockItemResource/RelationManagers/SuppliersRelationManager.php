<?php

namespace App\Filament\Resources\StockItemResource\RelationManagers;

use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Fournisseurs de l'article et prix d'achat (un article peut avoir plusieurs fournisseurs). */
class SuppliersRelationManager extends RelationManager
{
    protected static string $relationship = 'suppliers';

    protected static ?string $title = 'Fournisseurs et prix d\'achat';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()->can('stock.view');
    }

    public function isReadOnly(): bool
    {
        return ! auth()->user()->can('suppliers.manage');
    }

    private static function pivotFields(): array
    {
        return [
            TextInput::make('supplier_ref')->label('Référence fournisseur')->maxLength(80),
            TextInput::make('unit_price')->label('Prix d\'achat unitaire')->numeric()->minValue(0)->required(),
            Select::make('currency')->label('Devise')->options(['USD' => 'USD', 'CDF' => 'CDF'])->default('USD')->required(),
            TextInput::make('lead_time_days')->label('Délai (jours)')->integer()->minValue(0),
            Toggle::make('preferred')->label('Fournisseur préféré'),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components(self::pivotFields())->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table->recordTitleAttribute('name')->columns([
            TextColumn::make('name')->label('Fournisseur'),
            TextColumn::make('pivot.supplier_ref')->label('Réf. fournisseur')->placeholder('—'),
            TextColumn::make('pivot.unit_price')->label('Prix d\'achat')->formatStateUsing(fn ($state, $record) => money((float) $state, $record->pivot->currency, 'fr'))->alignEnd(),
            TextColumn::make('pivot.lead_time_days')->label('Délai')->suffix(' j')->placeholder('—'),
            IconColumn::make('pivot.preferred')->label('Préféré')->boolean(),
        ])->headerActions([
            AttachAction::make()->label('Ajouter un fournisseur')->preloadRecordSelect()
                ->schema(fn (AttachAction $action) => [$action->getRecordSelect()->label('Fournisseur'), ...self::pivotFields()]),
        ])->recordActions([EditAction::make(), DetachAction::make()->label('Retirer')]);
    }
}
