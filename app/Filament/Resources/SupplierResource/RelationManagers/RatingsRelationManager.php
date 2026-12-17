<?php

namespace App\Filament\Resources\SupplierResource\RelationManagers;

use App\Filament\Resources\InvoiceResource;
use App\Models\PurchaseOrder;
use App\Models\SupplierRating;
use App\Services\SupplierService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Évaluations du fournisseur (qualité, délai, prix), au plus une par commande reçue. */
class RatingsRelationManager extends RelationManager
{
    protected static string $relationship = 'ratings';

    protected static ?string $title = 'Évaluations';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()->can('stock.view');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        $stars = fn () => collect(range(1, 5))->mapWithKeys(fn ($n) => [$n => $n.' / 5'])->all();

        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['order', 'user'])->latest())->columns([
            TextColumn::make('created_at')->label('Date')->date('d/m/Y'),
            TextColumn::make('order.number')->label('Commande')->placeholder('Générale'),
            TextColumn::make('quality')->label('Qualité')->suffix(' / 5'),
            TextColumn::make('delay')->label('Délai')->suffix(' / 5'),
            TextColumn::make('price')->label('Prix')->suffix(' / 5'),
            TextColumn::make('overall')->label('Moyenne')->state(fn (SupplierRating $record) => num($record->overall(), 1, 'fr').' / 5')->weight('bold'),
            TextColumn::make('comment')->label('Commentaire')->placeholder('—')->limit(60),
            TextColumn::make('user.name')->label('Par')->placeholder('—'),
        ])->headerActions([
            Action::make('rate')->label('Évaluer')->icon('heroicon-o-star')->visible(fn () => auth()->user()->can('purchases.manage') || auth()->user()->can('stock.approve'))
                ->schema([
                    Select::make('purchase_order_id')->label('Commande évaluée')->placeholder('Évaluation générale')
                        ->options(fn () => PurchaseOrder::query()->where('supplier_id', $this->getOwnerRecord()->id)->whereIn('status', ['partially_received', 'received'])
                            ->whereDoesntHave('rating')->orderByDesc('id')->pluck('number', 'id')),
                    Select::make('quality')->label('Qualité')->options($stars())->required(),
                    Select::make('delay')->label('Respect des délais')->options($stars())->required(),
                    Select::make('price')->label('Prix')->options($stars())->required(),
                    TextInput::make('comment')->label('Commentaire')->maxLength(190),
                ])
                ->action(fn (array $data) => InvoiceResource::run(fn () => app(SupplierService::class)->rate($this->getOwnerRecord(), $data, auth()->user()), 'Évaluation enregistrée.')),
        ]);
    }
}
