# ELECINFO, plateforme digitale

Site web et plateforme de gestion d'ELECINFO (Kinshasa) : site public bilingue (FR/EN), CMS, CRM, demandes de devis,
devis en ligne, interventions techniques, simulateur solaire, espace client, back-office et API v1 pour une future application mobile.

## Démarrage local

Prérequis : PHP 8.3+ (extensions `gd`, `intl`, `pdo_sqlite`, `fileinfo`, `zip`), Composer 2, Node 20+.

```bash
composer install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite
# Dans .env : ADMIN_EMAIL, ADMIN_PASSWORD (votre compte super administrateur local),
# SEED_DEMO=true et DEMO_PASSWORD si vous voulez les données [DÉMO].
php artisan migrate --seed
php artisan storage:link
npm install && npm run build
php artisan serve
```

- Site public : http://localhost:8000/fr et /en
- Back-office : http://localhost:8000/admin (la double authentification est demandée à la première connexion des rôles sensibles)
- Tests : `php artisan test`

## Documentation

| Document | Contenu |
| --- | --- |
| [docs/architecture.md](docs/architecture.md) | Organisation du code, modules, règles métier et où elles vivent |
| [docs/deploiement-ovh.md](docs/deploiement-ovh.md) | Mise en ligne sur l'hébergement OVH Pro, domaine elecinfo.pro, sauvegardes |
| [docs/securite.md](docs/securite.md) | Mesures de sécurité, rôles, données personnelles |
| [docs/api.md](docs/api.md) | API v1 pour l'application mobile |
| [CLAUDE.md](CLAUDE.md) | Règles pour toute personne (ou agent) qui modifie le code |

## Données de démonstration

Les données de démonstration sont préfixées `[DÉMO]`, utilisent des adresses `@demo.invalid` et ne sont jamais chargées en production.
Aucun client, partenaire, témoignage ou réalisation n'est inventé : ces rubriques restent vides tant qu'ELECINFO n'a pas saisi de contenus réels autorisés.
