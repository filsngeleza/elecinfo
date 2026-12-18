<?php

namespace App\Filament\Resources;

use App\Models\Post;
use App\Models\SocialPost;
use App\Services\SocialPublisher;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Journal des publications sur les réseaux sociaux, avec relance manuelle des échecs. */
class SocialPostResource extends BaseResource
{
    protected static ?string $model = SocialPost::class;

    protected static ?string $viewPermission = 'cms.manage';

    protected static ?string $managePermission = 'cms.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Site web';

    protected static ?string $navigationLabel = 'Diffusions réseaux sociaux';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-megaphone';

    protected static ?string $modelLabel = 'diffusion';

    protected static ?int $navigationSort = 10;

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
        return $table->modifyQueryUsing(fn ($query) => $query->with('shareable'))->columns([
            TextColumn::make('created_at')->label('Prévue le')->dateTime('d/m/Y H:i', config('elecinfo.timezone'))->sortable(),
            TextColumn::make('network')->label('Réseau')->badge()->formatStateUsing(fn ($state) => SocialPost::NETWORKS[$state] ?? $state),
            TextColumn::make('content')->label('Contenu')->wrap()
                ->state(fn (SocialPost $record) => $record->shareable ? ($record->shareable instanceof Post ? 'Article : ' : 'Réalisation : ').$record->shareable->tr('title', 'fr') : '—'),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => SocialPost::STATUSES[$state] ?? $state)
                ->color(fn ($state) => ['sent' => 'success', 'failed' => 'danger', 'pending' => 'warning'][$state] ?? 'gray')
                ->description(fn (SocialPost $record) => $record->status === 'sent' ? null : $record->error),
            TextColumn::make('sent_at')->label('Publiée le')->dateTime('d/m/Y H:i', config('elecinfo.timezone'))->placeholder('—')
                ->url(fn (SocialPost $record) => $record->external_url, true),
        ])->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('network')->label('Réseau')->options(SocialPost::NETWORKS),
                SelectFilter::make('status')->label('Statut')->options(SocialPost::STATUSES),
            ])
            ->recordActions([
                Action::make('open')->label('Voir')->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (SocialPost $record) => $record->external_url, true)->visible(fn (SocialPost $record) => filled($record->external_url)),
                Action::make('retry')->label('Réessayer')->icon('heroicon-o-arrow-path')->requiresConfirmation()
                    ->visible(fn (SocialPost $record) => in_array($record->status, ['failed', 'skipped'], true) && static::allowed('cms.publish'))
                    ->action(function (SocialPost $record) {
                        $status = app(SocialPublisher::class)->retry($record);
                        Notification::make()->title(match ($status) {
                            'sent' => 'Publié.', 'failed' => 'Nouvel échec : '.$record->fresh()->error, null => 'En attente : le contenu n\'est pas encore visible sur le site.',
                            default => 'Non publié : '.$record->fresh()->error,
                        })->{$status === 'sent' ? 'success' : 'warning'}()->send();
                    }),
            ]);
    }
}
