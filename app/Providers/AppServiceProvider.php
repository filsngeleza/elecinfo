<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Audit;
use App\Services\SettingsRepository;
use App\Services\ShopOrderService;
use App\Services\ShopService;
use App\Services\StockService;
use App\Translation\SiteTextLoader;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Filament\Facades\Filament;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SettingsRepository::class);

        // Textes du site modifiés dans l'administration : ils remplacent ceux des fichiers de langue.
        $this->app->extend('translation.loader', fn ($loader) => new SiteTextLoader($loader));
    }

    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());
        // Site public : un chargement paresseux est une erreur (performance mobile). Back-office : simple avertissement,
        // les fiches détaillées affichent de petites relations à la demande.
        Model::handleLazyLoadingViolationUsing(function (Model $model, string $relation) {
            $request = $this->app->runningInConsole() && ! $this->app->runningUnitTests() ? null : request();
            if ($request && ($request->is('admin', 'admin/*', 'livewire*'))) {
                logger()->debug('Chargement paresseux (back-office) : '.$model::class.'::'.$relation);

                return;
            }
            throw new LazyLoadingViolationException($model, $relation);
        });
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        // Politique de mot de passe (ENF-SEC-02) : 10 caractères minimum, vérification contre les fuites connues en production.
        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(10)->letters()->numbers()->uncompromised()
            : Password::min(10)->letters()->numbers());

        // Le super administrateur a tous les droits (permissions vérifiées partout ailleurs).
        Gate::before(fn ($user) => $user->hasRole('super_admin') ? true : null);

        RateLimiter::for('forms', fn (Request $r) => [Limit::perMinute(5)->by($r->ip()), Limit::perDay(60)->by($r->ip())]);
        RateLimiter::for('shop', fn (Request $r) => Limit::perMinute(20)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('assistant', fn (Request $r) => Limit::perMinute(15)->by($r->ip()));
        RateLimiter::for('simulator', fn (Request $r) => Limit::perMinute(30)->by($r->ip()));
        RateLimiter::for('quote-link', fn (Request $r) => Limit::perMinute(20)->by($r->ip()));
        RateLimiter::for('login', fn (Request $r) => [
            Limit::perMinute(5)->by(mb_strtolower((string) $r->input('email')).'|'.$r->ip()),
            Limit::perHour(50)->by($r->ip()),
        ]);
        RateLimiter::for('api', fn (Request $r) => Limit::perMinute(60)->by($r->user()?->id ?: $r->ip()));

        VerifyEmail::createUrlUsing(function ($notifiable) {
            $locale = $notifiable->locale ?: 'fr';

            return URL::temporarySignedRoute($locale.'.verification.verify', now()->addMinutes(60), [
                'id' => $notifiable->getKey(),
                'hash' => sha1($notifiable->getEmailForVerification()),
            ]);
        });
        ResetPassword::createUrlUsing(function ($notifiable, string $token) {
            if ($notifiable->is_staff) {
                // La page de Filament exige un lien signé (middleware « signed ») : sans signature, « 403 Signature invalide ».
                return Filament::getPanel('admin')->getResetPasswordUrl($token, $notifiable);
            }

            return route(($notifiable->locale ?: 'fr').'.password.reset', ['token' => $token, 'email' => $notifiable->getEmailForPasswordReset()]);
        });

        // Journal d'audit des connexions (ENF-SEC-09).
        // M07 : le matériel d'intervention validé sort du stock.
        Event::listen('ticket.material_validated', fn ($m) => app(StockService::class)->onMaterialValidated($m));
        // M06 : facture soldée → commande payée ; connexion → le panier du visiteur rejoint le compte.
        Event::listen('invoice.paid', fn ($invoice) => app(ShopOrderService::class)->onInvoicePaid($invoice));
        Event::listen(Login::class, function (Login $e) {
            if ($e->user instanceof User && ! $e->user->is_staff && app()->bound('request') && request()->hasSession()) {
                app(ShopService::class)->mergeGuestCart($e->user, request()->session()->get('cart_token'));
            }
        });
        Event::listen(Login::class, function (Login $e) {
            $e->user->forceFill(['last_login_at' => now()])->saveQuietly();
            Audit::log('auth.login', $e->user, ['guard' => $e->guard], $e->user->getAuthIdentifier());
        });
        Event::listen(Logout::class, fn (Logout $e) => $e->user ? Audit::log('auth.logout', $e->user, [], $e->user->getAuthIdentifier()) : null);
        Event::listen(Failed::class, fn (Failed $e) => Audit::log('auth.failed', $e->user, ['email' => $e->credentials['email'] ?? null], null));
    }
}
