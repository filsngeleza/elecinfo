<?php

use App\Http\Controllers\PaymentWebhookController;
use App\Http\Controllers\Site\HealthController;
use App\Http\Middleware\ApiLocale;
use App\Http\Middleware\CanonicalHost;
use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsureClientAccount;
use App\Http\Middleware\PublishToSocialNetworks;
use App\Http\Middleware\RecordVisit;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Services\ErrorAlert;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // Santé du site pour la surveillance externe : hors du groupe « web » (ni session ni cookie,
        // donc aucune écriture en base à chaque contrôle).
        then: function () {
            Route::get('/sante', HealthController::class)->middleware('throttle:60,1')->name('health');
            // Notifications des prestataires de paiement (M09) : hors du groupe « web » (ni session ni jeton CSRF),
            // authentifiées par leur signature.
            Route::post('/webhooks/paiements/{gateway}', PaymentWebhookController::class)
                ->where('gateway', '[a-z0-9_-]+')->middleware('throttle:120,1')->name('payments.webhook');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'locale' => SetLocale::class,
            'client' => EnsureClientAccount::class,
            'api.locale' => ApiLocale::class,
        ]);
        $middleware->prepend(CanonicalHost::class);
        $middleware->append(SecurityHeaders::class);
        $middleware->appendToGroup('web', RecordVisit::class);
        $middleware->appendToGroup('web', EnsureActiveUser::class);
        $middleware->appendToGroup('web', PublishToSocialNetworks::class);
        $middleware->trustProxies(at: '*');
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : route(($request->segment(1) === 'en' ? 'en' : 'fr').'.login'));
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()?->is_staff ? '/admin' : route(($request->segment(1) === 'en' ? 'en' : 'fr').'.portal.dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Alerte e-mail en production (limitée, voir App\Services\ErrorAlert). La journalisation habituelle continue.
        $exceptions->report(function (Throwable $e) {
            app(ErrorAlert::class)->notify($e);
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
