# Architecture

## Pile technique

| Couche | Choix | Pourquoi |
| --- | --- | --- |
| Langage, framework | PHP 8.3, Laravel 13 | Fonctionne sur l'hébergement mutualisé OVH Pro, écosystème mûr |
| Base de données | MySQL (production), SQLite (développement, tests) | MySQL inclus dans l'offre OVH |
| Site public | Blade, Tailwind CSS 4, Alpine.js | Pages rendues côté serveur : rapides sur mobile et bien référencées |
| Back-office | Filament 5 | Écrans d'administration complets, contrôle d'accès par permission |
| Rôles et permissions | spatie/laravel-permission | 17 rôles du cahier des charges, permissions modifiables |
| PDF des devis | dompdf | Sans service externe |
| Images | intervention/image (GD) | Conversion WebP, suppression des métadonnées |
| API | Laravel Sanctum | Jetons personnels pour l'application mobile |

Polices et icônes sont hébergées localement (aucun appel à Google Fonts ou à un CDN).

## Contraintes de l'hébergement OVH Pro

- Pas de processus permanent : pas de file d'attente (`QUEUE_CONNECTION=sync`), les e-mails partent pendant la requête.
- Cron toutes les heures au mieux : aucune règle métier n'en dépend. La publication programmée et l'expiration des devis
  sont évaluées au moment de la requête (`App\Models\Concerns\Publishable`, `QuoteService::respond`).
- Les assets (CSS, JS) sont compilés avant l'envoi (`npm run build`), Node n'est pas nécessaire sur le serveur.

## Organisation du code

```
app/
  Models/                 Modèles Eloquent ; Concerns/ : traductions JSON, publication programmée, slugs localisés
  Services/               Règles métier : QuoteService, TicketService, SolarSizing, LeadService, AttachmentStore, MediaProcessor…
  Support/                Rbac (rôles et matrice), QuoteForm (questionnaires par domaine), helpers (lroute, money…)
  Http/Controllers/Site   Site public    Portal/ Espace client    Auth/ Comptes clients    Api/V1/ API mobile
  Filament/               Back-office : Resources/, Pages/ (Pipeline, Paramètres), Widgets/
config/elecinfo.php       Coordonnées, domaines, hypothèses du simulateur, seuils (surchargés par « Paramètres »)
lang/                     fr/ et en/ (routes localisées), en.json (traduction de l'interface)
database/seeders/         Rôles, contenus de départ (services, pages, FAQ), DemoSeeder ([DÉMO], hors production)
tests/                    Tests unitaires et fonctionnels (php artisan test)
```

## Modules et règles métier

| Module | Où | Règles principales (toutes testées) |
| --- | --- | --- |
| Site bilingue, SEO | `routes/web.php`, `resources/views/site` | URL localisées `/fr/...` et `/en/...`, hreflang, sitemap, données structurées |
| CMS | Filament « Contenus du site » | Brouillon / publié / programmé ; une réalisation n'est publiable qu'avec l'accord écrit du client ; témoignages validés par un responsable |
| CRM | `Client`, `Opportunity`, `CrmTask` | Un commercial ne voit que ses dossiers ; pas de doublon (e-mail puis téléphone normalisé +243) |
| Demandes de devis | `QuoteRequestController`, `QuoteRequestResource` | Questionnaire par domaine, pièces jointes privées, alerte au personnel |
| Devis | `QuoteService` | Calcul HT, remises, TVA ; validation au-delà du seuil (5 000 USD ou 10 % de remise par défaut) par une autre personne que l'auteur ; numéro DEV-AAAA-NNNN à l'émission ; lien client à usage unique stocké haché ; versions ; transformation en intervention |
| Interventions | `TicketService` | Numéro INT-AAAA-NNNN, délai cible selon la priorité (4 h, 24 h, 72 h, 7 j), transitions contrôlées, rapport obligatoire pour clôturer, historique |
| Simulateur solaire | `SolarSizing` (serveur) et `resources/js/solar.js` (aperçu) | Le calcul serveur fait foi ; hypothèses modifiables dans « Paramètres » |
| Espace client | `PortalController` | E-mail vérifié obligatoire ; rattachement à la fiche CRM par e-mail prouvé uniquement |
| API v1 | `routes/api.php` | Voir [api.md](api.md) |
