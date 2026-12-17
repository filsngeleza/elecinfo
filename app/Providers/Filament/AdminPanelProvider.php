<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\RequestPasswordReset;
use App\Http\Middleware\RunBackOfficeAutomation;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Back-office ELECINFO (M20). Accès réservé au personnel actif ; MFA obligatoire pour les rôles sensibles (ENF-SEC-03).
 */
class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->passwordReset(RequestPasswordReset::class)
            ->profile(isSimple: false)
            ->multiFactorAuthentication(
                [AppAuthentication::make()->recoverable()],
                // Filament évalue cette règle dès le démarrage, y compris en ligne de commande (key:generate) :
                // sans clé d'application, la session chiffrée n'est pas lisible et il n'y a pas d'utilisateur.
                isRequired: fn () => filled(config('app.key')) && (bool) auth()->user()?->requiresMfa(),
            )
            ->brandName('ELECINFO')
            ->brandLogo(asset('brand/elecinfo_logo-secondaire-horizontal-sans-signature_couleur.svg'))
            ->darkModeBrandLogo(asset('brand/elecinfo_logo-secondaire-horizontal-sans-signature_fond-sombre.svg'))
            ->brandLogoHeight('2.25rem')
            ->favicon(asset('icons/favicon.svg'))
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->colors([
                'primary' => Color::hex('#0B5E33'),
                'success' => Color::hex('#1A8C44'),
                'warning' => Color::hex('#F2A007'),
                'danger' => Color::Red,
                'gray' => Color::Slate,
                'info' => Color::hex('#0C1E26'),
            ])
            ->font('Inter', url: asset('fonts/inter/inter.css'), provider: LocalFontProvider::class)
            ->databaseNotifications()
            ->sidebarCollapsibleOnDesktop()
            ->navigationGroups([
                NavigationGroup::make('Ventes et clients'),
                NavigationGroup::make('Finance'),
                NavigationGroup::make('Projets'),
                NavigationGroup::make('Interventions'),
                NavigationGroup::make('Maintenance'),
                NavigationGroup::make('Stocks'),
                NavigationGroup::make('Achats'),
                NavigationGroup::make('Boutique'),
                NavigationGroup::make('Ressources humaines'),
                NavigationGroup::make('Communication'),
                NavigationGroup::make('Catalogue et tarifs'),
                NavigationGroup::make('Site web'),
                NavigationGroup::make('Actualités et médias'),
                NavigationGroup::make('Documents'),
                NavigationGroup::make('Suivi du site'),
                NavigationGroup::make('Administration')->collapsed(),
            ])
            ->navigationItems([
                NavigationItem::make('Portail technicien')->url('/technicien', shouldOpenInNewTab: true)
                    ->icon('heroicon-o-device-phone-mobile')->group('Interventions')->sort(9)
                    ->visible(fn () => (bool) auth()->user()?->can('tickets.update_status')),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([Dashboard::class])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                RunBackOfficeAutomation::class,
            ]);
    }
}
