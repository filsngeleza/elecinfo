# ELECINFO : consignes pour les contributeurs (humains et agents)

- Stack : Laravel 13 (PHP 8.3+), MySQL en production (OVH Web Pro), SQLite en développement et en tests, Blade + Tailwind 4 + Alpine pour le site public, Filament 5 pour le back-office.
- Langues : toute chaîne visible passe par `__()` (clé en français, traduction dans `lang/en.json`). Les contenus en base sont des champs JSON par langue (`App\Models\Concerns\HasTranslations`).
- Routes publiques : nommées `fr.*` / `en.*`, utiliser `lroute('nom')` dans les vues.
- Ne jamais inventer de clients, partenaires, témoignages, certifications ou réalisations. Les données de démonstration sont préfixées `[DÉMO]` et ne sont chargées qu'avec `SEED_DEMO=true` hors production.
  Exception demandée par la direction : les contenus publics de démonstration (prix, matériel, exemples de réalisations, articles) peuvent être affichés en production via `php artisan elecinfo:demo charger|retirer` ; ils portent `is_demo`, le préfixe `[DÉMO]` et le badge « Exemple fictif (démo) ». Jamais de faux témoignages ni de faux partenaires.
- Aucun secret dans le dépôt. Voir `.env.example`.
- Tests : `php artisan test`. Toute règle métier (devis, interventions, simulateur, permissions) doit être couverte par un test.
- Hébergement OVH Pro : pas de processus permanent ni de cron fréquent. Les règles temporelles (publication programmée) sont évaluées à la requête ; les e-mails partent en synchrone.
