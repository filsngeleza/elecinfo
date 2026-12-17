<?php

namespace App\Filament\Resources;

use App\Models\ProductReview;
use App\Services\ShopOrderService;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Avis clients (achats vérifiés) : publiés seulement après modération (M06). */
class ProductReviewResource extends BaseResource
{
    protected static ?string $model = ProductReview::class;

    protected static ?string $viewPermission = 'shop.moderate';

    protected static ?string $managePermission = 'shop.moderate';

    protected static string|\UnitEnum|null $navigationGroup = 'Boutique';

    protected static ?string $navigationLabel = 'Avis clients';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-star';

    protected static ?string $modelLabel = 'avis';

    protected static ?string $pluralModelLabel = 'avis';

    protected static ?int $navigationSort = 3;

    public const STATUSES = ['pending' => 'À modérer', 'approved' => 'Publié', 'rejected' => 'Refusé'];

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false; // l'avis reste celui du client : publier ou refuser
    }

    public static function getNavigationBadge(): ?string
    {
        $n = ProductReview::query()->where('status', 'pending')->count();

        return $n ? (string) $n : null;
    }

    public static function table(Table $table): Table
    {
        $svc = fn () => app(ShopOrderService::class);

        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['product', 'user']))->columns([
            TextColumn::make('product.name')->label('Produit')->getStateUsing(fn (ProductReview $record) => $record->product?->tr('name', 'fr')),
            TextColumn::make('rating')->label('Note')->formatStateUsing(fn ($state) => str_repeat('★', (int) $state)),
            TextColumn::make('body')->label('Avis')->limit(80)->wrap()->description(fn (ProductReview $record) => $record->title),
            TextColumn::make('user.name')->label('Client'),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => self::STATUSES[$state] ?? $state)
                ->color(fn ($state) => ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'][$state] ?? 'gray'),
            TextColumn::make('created_at')->label('Reçu le')->date('d/m/Y')->sortable(),
        ])->defaultSort('created_at', 'desc')
            ->filters([SelectFilter::make('status')->label('Statut')->options(self::STATUSES)->default('pending')])
            ->recordActions([
                Action::make('approve')->label('Publier')->icon('heroicon-o-check')->color('success')->visible(fn (ProductReview $record) => $record->status !== 'approved')
                    ->requiresConfirmation()->action(fn (ProductReview $record) => InvoiceResource::run(fn () => $svc()->moderate($record, true, auth()->user()), 'Avis publié.')),
                Action::make('reject')->label('Refuser')->icon('heroicon-o-x-mark')->color('danger')->visible(fn (ProductReview $record) => $record->status !== 'rejected')
                    ->schema([TextInput::make('note')->label('Motif (interne)')->required()->maxLength(190)])
                    ->action(fn (ProductReview $record, array $data) => InvoiceResource::run(fn () => $svc()->moderate($record, false, auth()->user(), $data['note']), 'Avis refusé.')),
            ]);
    }
}
