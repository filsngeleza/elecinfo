<?php

namespace App\Filament\Resources;

use App\Models\Client;
use App\Models\User;
use App\Services\Audit;
use App\Services\UserAccounts;
use App\Support\Rbac;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Password;
use Spatie\Permission\Models\Role;

/** Comptes du personnel et des clients. Aucun mot de passe n'est saisi par l'administrateur : l'utilisateur le définit via un lien. */
class UserResource extends BaseResource
{
    protected static ?string $model = User::class;

    protected static ?string $viewPermission = 'users.manage';

    protected static ?string $managePermission = 'users.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Administration';

    protected static ?string $navigationLabel = 'Utilisateurs';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-identification';

    protected static ?string $modelLabel = 'utilisateur';

    protected static ?int $navigationSort = 1;

    /** Suppression possible avec la permission users.manage ; les règles détaillées sont dans UserAccounts. */
    public static function canDelete(Model $record): bool
    {
        return static::allowed('users.manage') && ! $record->is(auth()->user());
    }

    /** Pas de suppression en masse : chaque compte est vérifié et confirmé un par un. */
    public static function canDeleteAny(): bool
    {
        return false;
    }

    /** Rôles attribuables : seul un super administrateur peut attribuer ce rôle. */
    public static function assignableRoles(): array
    {
        $isSuper = auth()->user()->hasRole('super_admin');

        return Role::query()->orderBy('id')->pluck('name')
            ->reject(fn ($n) => $n === 'super_admin' && ! $isSuper)
            ->mapWithKeys(fn ($n) => [$n => Rbac::ROLES[$n] ?? $n])->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Compte')->schema([
                TextInput::make('name')->label('Nom complet')->required()->maxLength(120),
                TextInput::make('email')->label('E-mail')->email()->required()->unique(ignoreRecord: true),
                TextInput::make('phone')->label('Téléphone')->tel(),
                Select::make('locale')->label('Langue')->options(config('elecinfo.locales'))->default('fr'),
                Toggle::make('is_staff')->label('Membre du personnel (accès au back-office)')->live()->default(true),
                Toggle::make('is_active')->label('Compte actif')->default(true)
                    ->disabled(fn ($record) => $record?->is(auth()->user()))->helperText('Désactiver plutôt que supprimer : l\'historique est conservé.'),
            ])->columns(2),
            Section::make('Rôles')->schema([
                Select::make('role_names')->label('Rôles')->multiple()->options(fn () => self::assignableRoles())
                    ->disabled(fn ($record) => $record?->is(auth()->user()))
                    ->helperText('Les permissions de chaque rôle se règlent dans « Rôles et permissions ». La double authentification est exigée pour la direction, la finance, les responsables et les administrateurs.'),
            ])->visible(fn (Get $get) => (bool) $get('is_staff')),
            Section::make('Espace client')->schema([
                Select::make('client_id')->label('Fiche client rattachée')->options(fn () => Client::query()->orderBy('name')->pluck('name', 'id'))->searchable()
                    ->helperText('Le client ne voit que les demandes, devis et interventions de cette fiche.'),
                Toggle::make('can_approve_orders')->label('Peut valider les commandes de son entreprise')
                    ->helperText('Utile quand la fiche client exige une validation interne des commandes de la boutique.'),
            ])->visible(fn (Get $get) => ! $get('is_staff')),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Nom')->searchable()->description(fn ($record) => $record->email),
            TextColumn::make('roles.name')->label('Rôles')->badge()->formatStateUsing(fn ($state) => Rbac::ROLES[$state] ?? $state),
            TextColumn::make('client.name')->label('Client')->placeholder('—')->toggleable(),
            IconColumn::make('is_active')->label('Actif')->boolean(),
            IconColumn::make('mfa')->label('Double authentification')->boolean()->state(fn ($record) => filled($record->app_authentication_secret)),
            TextColumn::make('last_login_at')->label('Dernière connexion')->dateTime('d/m/Y H:i', config('elecinfo.timezone'))->placeholder('Jamais')->sortable(),
        ])->defaultSort('name')
            ->filters([
                TernaryFilter::make('is_staff')->label('Personnel')->default(true),
                TernaryFilter::make('is_active')->label('Actifs'),
                SelectFilter::make('roles')->label('Rôle')->relationship('roles', 'name')->getOptionLabelFromRecordUsing(fn ($record) => Rbac::ROLES[$record->name] ?? $record->name),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('invite')->label('Lien de mot de passe')->icon('heroicon-o-key')->color('gray')
                    ->requiresConfirmation()->modalDescription('Un e-mail avec un lien pour définir ou réinitialiser le mot de passe sera envoyé à l\'utilisateur.')
                    ->action(function (User $record) {
                        $status = Password::broker()->sendResetLink(['email' => $record->email]);
                        Audit::log('user.password_link', $record);
                        Notification::make()->title($status === Password::RESET_LINK_SENT ? 'Lien envoyé.' : 'Envoi impossible pour le moment, réessayez dans une minute.')
                            ->{$status === Password::RESET_LINK_SENT ? 'success' : 'warning'}()->send();
                    }),
                self::deleteAction(),
                Action::make('resetMfa')->label('Réinitialiser la double authentification')->icon('heroicon-o-device-phone-mobile')->color('danger')
                    ->visible(fn (User $record) => filled($record->app_authentication_secret) && auth()->user()->hasAnyRole(['super_admin', 'administrateur']) && ! $record->is(auth()->user()))
                    ->requiresConfirmation()->modalDescription('À utiliser si l\'utilisateur a perdu son téléphone et ses codes de secours, après vérification de son identité.')
                    ->action(function (User $record) {
                        $record->forceFill(['app_authentication_secret' => null, 'app_authentication_recovery_codes' => null])->save();
                        Audit::log('user.mfa_reset', $record);
                    }),
            ]);
    }

    /** Supprime le compte après confirmation, ou explique pourquoi c'est impossible (désactiver à la place). */
    public static function deleteAction(): Action
    {
        return Action::make('deleteAccount')->label('Supprimer')->icon('heroicon-o-trash')->color('danger')
            ->visible(fn (User $record) => static::canDelete($record))
            ->requiresConfirmation()
            ->modalHeading(fn (User $record) => 'Supprimer le compte de '.$record->name.' ?')
            ->modalDescription(function (User $record) {
                $reasons = app(UserAccounts::class)->blockers($record, auth()->user());

                return $reasons
                    ? 'Suppression impossible : '.implode(' ', $reasons)
                    : 'Le compte sera supprimé définitivement et la personne ne pourra plus se connecter. Les devis, documents et autres éléments qu\'elle a créés sont conservés. Pour garder l\'accès possible plus tard, désactivez plutôt le compte.';
            })
            ->modalSubmitAction(fn ($action, User $record) => app(UserAccounts::class)->blockers($record, auth()->user()) ? false : $action->label('Supprimer définitivement'))
            ->action(function (User $record, $livewire) {
                try {
                    app(UserAccounts::class)->delete($record, auth()->user());
                } catch (\DomainException $e) {
                    Notification::make()->danger()->title('Suppression impossible')->body($e->getMessage())->send();

                    return;
                }
                Notification::make()->success()->title('Compte supprimé.')->send();
                if ($livewire instanceof \Filament\Resources\Pages\EditRecord) {
                    $livewire->redirect(static::getUrl('index'));
                }
            });
    }

    /** Applique les rôles demandés en refusant toute élévation non autorisée. */
    public static function syncRoles(User $user, array $roles): void
    {
        $allowed = array_keys(self::assignableRoles());
        $roles = array_values(array_intersect($roles, $allowed));
        // Un non-super-administrateur ne peut ni retirer ni accorder le rôle super_admin.
        if (! auth()->user()->hasRole('super_admin') && $user->hasRole('super_admin')) {
            $roles[] = 'super_admin';
        }
        $before = $user->roles->pluck('name')->sort()->values()->all();
        $user->syncRoles($roles);
        $after = $user->fresh()->roles->pluck('name')->sort()->values()->all();
        if ($before !== $after) {
            Audit::log('user.roles', $user, ['before' => $before, 'after' => $after]);
        }
    }
}
