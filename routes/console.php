<?php

use App\Ai\SiteAssistant;
use App\Models\User;
use App\Services\CommunicationService;
use App\Services\HrService;
use App\Services\MaintenanceService;
use App\Services\ProjectAutomation;
use App\Services\SocialPublisher;
use App\Services\SupplierService;
use App\Support\DemoContent;
use App\Support\Rbac;
use App\Support\SiteTexts;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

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
})->purpose('Crée ou réinitialise le super administrateur depuis ADMIN_EMAIL / ADMIN_PASSWORD');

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

    $demo = app(DemoContent::class);
    $counts = $action === 'charger' ? $demo->load() : $demo->remove();
    $labels = ['price_items' => 'lignes de la grille de prix', 'products' => 'produits', 'case_studies' => 'réalisations et projets', 'posts' => 'articles', 'solar_prices' => 'prix du simulateur', 'images' => 'illustrations'];
    $this->info($action === 'charger' ? 'Contenus [DÉMO] chargés :' : 'Contenus [DÉMO] retirés :');
    foreach ($counts as $k => $n) {
        $this->line("  - {$n} ".($labels[$k] ?? $k));
    }
    if ($action === 'charger' && $counts['solar_prices'] === 0) {
        $this->warn('Prix du simulateur non modifiés : des prix réels sont déjà saisis.');
    }

    return 0;
})->purpose('Charger ou retirer les contenus de démonstration du site public');

/*
 * Ajoute les permissions apparues dans une nouvelle version (App\Support\Rbac) et les accorde aux rôles
 * prévus par la matrice. Ne retire rien : les ajustements faits dans l'administration sont conservés.
 * Appelée à chaque déploiement.
 */
Artisan::command('elecinfo:permissions', function () {
    $registrar = app(PermissionRegistrar::class);
    $registrar->forgetCachedPermissions();
    $added = [];
    foreach (array_keys(Rbac::PERMISSIONS) as $name) {
        $perm = Permission::findOrCreate($name, 'web');
        if ($perm->wasRecentlyCreated) {
            $added[] = $name;
        }
    }
    foreach (Rbac::matrix() as $roleName => $perms) {
        $role = Role::findOrCreate($roleName, 'web');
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
    $r = app(ProjectAutomation::class)->run();
    $this->info("Alertes envoyées : {$r['alerts']} ; rapports produits : {$r['reports']}.");
})->purpose('Alertes de retard et rapports périodiques des projets');

Schedule::command('elecinfo:projects')->hourly()->withoutOverlapping();

/*
 * Maintenance (M11) : ordres de travail préventifs, alertes de retard, fins de garantie, SLA dépassés.
 * Même fonctionnement que les projets : tâche planifiée horaire si possible, sinon lors d'une visite du back-office.
 */
Artisan::command('elecinfo:maintenance', function () {
    $r = app(MaintenanceService::class)->run();
    $this->info("Ordres de travail : {$r['work_orders']} ; retards : {$r['overdue']} ; garanties : {$r['warranties']} ; SLA dépassés : {$r['sla']}.");
})->purpose('Maintenance préventive, garanties et SLA');

Schedule::command('elecinfo:maintenance')->hourly()->withoutOverlapping();

/*
 * Fournisseurs et partenaires (M15) : échéances de contrats et documents administratifs expirés ou expirant.
 */
Artisan::command('elecinfo:suppliers', function () {
    $r = app(SupplierService::class)->alertDeadlines();
    $this->info("Contrats : {$r['contracts']} ; documents : {$r['documents']}.");
})->purpose('Alertes d\'échéance des contrats et documents fournisseurs');

Schedule::command('elecinfo:suppliers')->daily()->withoutOverlapping();

/*
 * Ressources humaines (M14) : certifications et habilitations expirant dans les 60 jours.
 */
Artisan::command('elecinfo:hr', function () {
    $n = app(HrService::class)->alertExpiring();
    $this->info("Alertes d'échéance envoyées : {$n}.");
})->purpose('Alertes d\'expiration des certifications et habilitations du personnel');

Schedule::command('elecinfo:hr')->daily()->withoutOverlapping();

/*
 * Communication (M17) : rappels de rendez-vous (24 h avant), relances de factures échues, lots de campagnes.
 */
Artisan::command('elecinfo:communication', function () {
    $r = app(CommunicationService::class)->run();
    $this->info("Rappels : {$r['reminders']} ; relances : {$r['dunning']} ; messages de campagne : {$r['campaigns']}.");
})->purpose('Rappels de rendez-vous, relances de paiement et envoi des campagnes');

Schedule::command('elecinfo:communication')->hourly()->withoutOverlapping();

/*
 * Aide automatique (M19) : purge des questions de l'assistant au-delà de la durée de conservation.
 */
Artisan::command('elecinfo:ai', function () {
    $n = SiteAssistant::purge();
    $this->info("Questions de l'assistant supprimées : {$n}.");
})->purpose('Purge du journal de l\'assistant du site');

Schedule::command('elecinfo:ai')->daily()->withoutOverlapping();

/*
 * Réseaux sociaux : envoie les publications en attente (articles et réalisations publiés, y compris à date programmée).
 * Les visites du site s'en chargent déjà ; la tâche horaire est un filet de sécurité.
 */
Artisan::command('elecinfo:social', function () {
    $r = app(SocialPublisher::class)->run();
    $this->info("Réseaux sociaux : {$r['sent']} publiées, {$r['failed']} en échec, {$r['skipped']} non publiées.");

    return 0;
})->purpose('Publie sur les réseaux sociaux les contenus du site en attente de diffusion');

Schedule::command('elecinfo:social')->hourly()->withoutOverlapping();

/*
 * Recense les textes des pages publiques (chaînes __() des vues) pour les rendre modifiables
 * dans « Site web > Textes du site ». Sans effet sur les textes déjà modifiés. Lancé à chaque déploiement.
 */
Artisan::command('elecinfo:textes', function () {
    $r = SiteTexts::sync();
    $this->info("Textes du site : {$r['total']} textes recensés, {$r['added']} nouveaux.");

    return 0;
})->purpose('Recense les textes du site public modifiables dans l\'administration');
