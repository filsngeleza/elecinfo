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
