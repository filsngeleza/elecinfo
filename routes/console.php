<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;

/*
 * Crée ou réinitialise le compte super administrateur à partir des variables d'environnement
 * ADMIN_EMAIL et ADMIN_PASSWORD (jamais de mot de passe dans le code ni en argument de commande).
 * Utilisé par le déploiement quand le secret ADMIN_PASSWORD est présent. La double authentification
 * déjà configurée est conservée.
 */
Artisan::command('elecinfo:admin', function () {
    $email = env('ADMIN_EMAIL');
    $password = env('ADMIN_PASSWORD');
    if (! $email || ! $password) {
        $this->warn('ADMIN_EMAIL / ADMIN_PASSWORD non définis : aucun changement.');

        return 0;
    }

    $user = User::query()->firstOrNew(['email' => $email]);
    $created = ! $user->exists;
    $user->forceFill([
        'name' => $user->name ?: env('ADMIN_NAME', 'Administrateur ELECINFO'),
        'password' => $password,
        'is_staff' => true,
        'is_active' => true,
        'email_verified_at' => $user->email_verified_at ?? now(),
    ])->save();
    $user->assignRole('super_admin');

    $this->info(($created ? 'Compte administrateur créé' : 'Mot de passe administrateur réinitialisé').' : '.$email);
    $this->line('Accès au back-office : '.($user->fresh()->canAccessPanel(filament()->getPanel('admin')) ? 'oui' : 'NON'));

    return 0;
})->purpose("Crée ou réinitialise le super administrateur depuis ADMIN_EMAIL / ADMIN_PASSWORD");

/*
 * Contenus de démonstration du site public : prix, matériel, réalisations et articles marqués « [DÉMO] ».
 *   php artisan elecinfo:demo charger   (ou load)
 *   php artisan elecinfo:demo retirer   (ou remove) : supprime d'un coup tout ce qui a été chargé
 * En production, --force est exigé (utilisé par le déploiement quand on choisit « charger » ou « retirer »).
 */
Artisan::command('elecinfo:demo {action : charger ou retirer} {--force : confirmer en production}', function (string $action) {
    $action = ['load' => 'charger', 'remove' => 'retirer'][$action] ?? $action;
    if (! in_array($action, ['charger', 'retirer'], true)) {
        $this->error('Action inconnue : utilisez « charger » ou « retirer ».');

        return 1;
    }
    if (app()->isProduction() && ! $this->option('force')) {
        $this->error('Production : ajoutez --force pour confirmer.');

        return 1;
    }

    $demo = app(\App\Support\DemoContent::class);
    $counts = $action === 'charger' ? $demo->load() : $demo->remove();
    $labels = ['price_items' => 'lignes de la grille de prix', 'products' => 'produits', 'case_studies' => 'réalisations et projets', 'posts' => 'articles', 'solar_prices' => 'prix du simulateur'];
    $this->info($action === 'charger' ? 'Contenus [DÉMO] chargés :' : 'Contenus [DÉMO] retirés :');
    foreach ($counts as $k => $n) {
        $this->line("  - {$n} ".($labels[$k] ?? $k));
    }
    if ($action === 'charger' && $counts['solar_prices'] === 0) {
        $this->warn('Prix du simulateur non modifiés : des prix réels sont déjà saisis.');
    }

    return 0;
})->purpose('Charger ou retirer les contenus de démonstration du site public');
