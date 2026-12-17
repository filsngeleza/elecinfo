<?php

namespace App\Filament\Resources\SourcingRequestResource\RelationManagers;

use App\Models\Supplier;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class OffersRelationManager extends RelationManager
{
    protected static string $relationship = 'offers';

    protected static ?string $title = 'Offres reçues';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()->can('stock.view');
    }

    public function isReadOnly(): bool
    {
        return $this->getOwnerRecord()->status !== 'open' || ! auth()->user()->can('purchases.manage');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('supplier_id')->label('Fournisseur')->options(fn () => Supplier::query()->where('active', true)->orderBy('name')->pluck('name', 'id'))->searchable()->required()
                ->unique(ignoreRecord: true, modifyRuleUsing: fn ($rule) => $rule->where('sourcing_request_id', $this->getOwnerRecord()->id)),
            TextInput::make('amount')->label('Montant total de l\'offre')->numeric()->minValue(0.01)->required(),
            Select::make('currency')->label('Devise')->options(['USD' => 'USD', 'CDF' => 'CDF'])->default('USD')->required(),
            TextInput::make('lead_time_days')->label('Délai de livraison (jours)')->integer()->minValue(0),
            TextInput::make('warranty_months')->label('Garantie (mois)')->integer()->minValue(0),
            DatePicker::make('valid_until')->label('Offre valable jusqu\'au')->native(false),
            TextInput::make('notes')->label('Remarques')->maxLength(190)->columnSpanFull(),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('supplier.name')->label('Fournisseur')->weight('bold'),
            TextColumn::make('amount')->label('Montant')->formatStateUsing(fn ($state, $record) => money((float) $state, $record->currency, 'fr'))->alignEnd(),
            TextColumn::make('lead_time_days')->label('Délai')->suffix(' j')->placeholder('—'),
            TextColumn::make('warranty_months')->label('Garantie')->suffix(' mois')->placeholder('—'),
            TextColumn::make('valid_until')->label('Validité')->date('d/m/Y')->placeholder('—'),
            TextColumn::make('notes')->label('Remarques')->placeholder('—')->limit(50),
        ])->headerActions([CreateAction::make()->label('Ajouter une offre')])->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
