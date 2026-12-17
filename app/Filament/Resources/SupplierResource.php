<?php

namespace App\Filament\Resources;

use App\Models\StockItem;
use App\Models\Supplier;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Répertoire des fournisseurs (M07, enrichi par M15). Recherche par nom ou catégorie de produits. */
class SupplierResource extends BaseResource
{
    protected static ?string $model = Supplier::class;

    protected static ?string $viewPermission = 'stock.view';

    protected static ?string $managePermission = 'suppliers.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Achats';

    protected static ?string $navigationLabel = 'Fournisseurs';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-truck';

    protected static ?string $modelLabel = 'fournisseur';

    protected static ?int $navigationSort = 1;

    public static function canDelete(Model $record): bool
    {
        return parent::canDelete($record) && ! $record->purchaseOrders()->exists();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextInput::make('name')->label('Raison sociale')->required()->maxLength(190),
                Select::make('categories')->label('Catégories de produits')->multiple()->options(StockItem::CATEGORIES),
                TextInput::make('contact_name')->label('Contact')->maxLength(190),
                TextInput::make('email')->label('E-mail')->email()->maxLength(190),
                TextInput::make('phone')->label('Téléphone')->tel()->maxLength(40),
                TextInput::make('address')->label('Adresse')->maxLength(190),
                TextInput::make('country')->label('Pays')->maxLength(60),
                Select::make('currency')->label('Devise de facturation')->options(['USD' => 'USD', 'CDF' => 'CDF'])->default('USD')->required(),
                TextInput::make('payment_terms')->label('Conditions de paiement')->maxLength(190),
                TextInput::make('lead_time_days')->label('Délai de livraison habituel (jours)')->integer()->minValue(0),
                Toggle::make('active')->label('Actif')->default(true),
                Textarea::make('notes')->label('Notes')->rows(2)->columnSpanFull(),
            ])->columns(2),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextEntry::make('name')->label('Raison sociale')->weight('bold'),
                TextEntry::make('categories')->label('Catégories')->formatStateUsing(fn ($state) => StockItem::CATEGORIES[$state] ?? $state)->badge()->placeholder('—'),
                TextEntry::make('contact_name')->label('Contact')->placeholder('—'),
                TextEntry::make('phone')->label('Téléphone')->placeholder('—'),
                TextEntry::make('email')->label('E-mail')->placeholder('—'),
                TextEntry::make('address')->label('Adresse')->placeholder('—'),
                TextEntry::make('currency')->label('Devise'),
                TextEntry::make('payment_terms')->label('Conditions')->placeholder('—'),
                TextEntry::make('lead_time_days')->label('Délai habituel')->suffix(' jours')->placeholder('—'),
                TextEntry::make('notes')->label('Notes')->placeholder('—')->columnSpanFull(),
            ])->columns(3),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Fournisseur')->weight('bold')->description(fn ($record) => $record->contact_name)
                ->searchable(query: fn (Builder $query, string $search) => $query->search($search)),
            TextColumn::make('categories')->label('Catégories')->formatStateUsing(fn ($state) => StockItem::CATEGORIES[$state] ?? $state)->badge(),
            TextColumn::make('phone')->label('Téléphone')->placeholder('—'),
            TextColumn::make('lead_time_days')->label('Délai')->suffix(' j')->placeholder('—'),
            IconColumn::make('active')->label('Actif')->boolean(),
        ])->defaultSort('name')
            ->filters([Filter::make('active')->label('Actifs')->default()->query(fn (Builder $query) => $query->where('active', true))])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }
}
