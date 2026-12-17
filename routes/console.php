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
 * Ajoute les permissions apparues dans une nouvelle version (App\Support\Rbac) et les accorde aux rôles
 * prévus par la matrice. Ne retire rien : les ajustements faits dans l'administration sont conservés.
 * Appelée à chaque déploiement.
 */
Artisan::command('elecinfo:permissions', function () {
    $registrar = app(\Spatie\Permission\PermissionRegistrar::class);
    $registrar->forgetCachedPermissions();
    $added = [];
    foreach (array_keys(\App\Support\Rbac::PERMISSIONS) as $name) {
        $perm = \Spatie\Permission\Models\Permission::findOrCreate($name, 'web');
        if ($perm->wasRecentlyCreated) {
            $added[] = $name;
        }
    }
    foreach (\App\Support\Rbac::matrix() as $roleName => $perms) {
        $role = \Spatie\Permission\Models\Role::findOrCreate($roleName, 'web');
        $new = array_values(array_intersect($perms, $added));
        if ($new !== []) {
            $role->givePermissionTo($new);
        }
    }
    $registrar->forgetCachedPermissions();
    $this->info($added ? 'Permissions ajoutées : '.implode(', ', $added) : 'Aucune nouvelle permission.');

    return 0;
})->purpose('Ajoute les nouvelles permissions et les accorde selon la matrice des rôles');

/*
 * Tâches automatiques des projets (alertes de retard, rapports périodiques PDF).
 * À planifier toutes les heures dans OVH (Hébergement → Tâches planifiées) si possible ;
 * sinon elles s'exécutent au plus une fois par heure lors d'une visite du back-office.
 */
Artisan::command('elecinfo:projects', function () {
    $r = app(\App\Services\ProjectAutomation::class)->run();
    $this->info("Alertes envoyées : {$r['alerts']} ; rapports produits : {$r['reports']}.");
})->purpose('Alertes de retard et rapports périodiques des projets');

\Illuminate\Support\Facades\Schedule::command('elecinfo:projects')->hourly()->withoutOverlapping();
