<?php

namespace App\Filament\Resources;

use App\Http\Controllers\Site\ContactController;
use App\Models\BlockedMessage;
use App\Services\ContactMessageService;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Messages de contact mis de côté par le filtre anti-spam : à supprimer, ou à remettre dans le circuit. */
class BlockedMessageResource extends BaseResource
{
    protected static ?string $model = BlockedMessage::class;

    protected static ?string $viewPermission = 'crm.view_all';

    protected static ?string $managePermission = 'crm.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Ventes et clients';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shield-exclamation';

    protected static ?string $modelLabel = 'message suspect';

    protected static ?string $pluralModelLabel = 'messages suspects';

    protected static ?string $navigationLabel = 'Messages suspects';

    protected static ?int $navigationSort = 9;

    public static function getNavigationBadge(): ?string
    {
        $n = BlockedMessage::query()->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'gray';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('created_at')->label('Reçu le')->dateTime('d/m/Y H:i', config('elecinfo.timezone'))->sortable(),
            TextColumn::make('name')->label('Nom')->searchable()->description(fn (BlockedMessage $r) => $r->email ?: $r->phone),
            TextColumn::make('subject')->label('Objet')->formatStateUsing(fn ($state) => ContactController::subjects()[$state] ?? $state),
            TextColumn::make('message')->label('Message')->limit(200)->wrap()->searchable(),
            TextColumn::make('motifs')->label('Pourquoi')->state(fn (BlockedMessage $r) => $r->reasonLabels())->listWithLineBreaks()->wrap(),
            TextColumn::make('ip')->label('Adresse IP')->toggleable(isToggledHiddenByDefault: true),
        ])->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Aucun message suspect')
            ->recordActions([
                Action::make('release')->label('Ce n\'est pas du spam')->icon('heroicon-o-check')->color('success')
                    ->visible(fn () => static::allowed('crm.manage'))
                    ->requiresConfirmation()
                    ->modalDescription('La fiche client est créée, l\'équipe est prévenue et l\'expéditeur reçoit l\'accusé de réception habituel.')
                    ->action(function (BlockedMessage $record) {
                        $client = app(ContactMessageService::class)->release($record);
                        $client
                            ? Notification::make()->title('Message transmis à l\'équipe')->success()->send()
                            : Notification::make()->title('Ce message a déjà été traité')->warning()->send();
                    }),
                DeleteAction::make()->visible(fn (BlockedMessage $record) => static::canDelete($record)),
            ])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()->visible(fn () => static::canDeleteAny())])]);
    }
}
