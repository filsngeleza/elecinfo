# Suivi du site : SEO, statistiques et santé

Tout est gratuit et fonctionne sur l'hébergement OVH Pro (pas de processus permanent, pas de cron).

## Ce que fait le site

| Sujet | Où | Détail |
|---|---|---|
| Adresse unique | `App\Http\Middleware\CanonicalHost` | `elecinfo.pro` → `https://www.elecinfo.pro` en 301 (`APP_FORCE_CANONICAL_HOST=true` en production). Évite le contenu en double dans Google. |
| Métadonnées | `resources/views/partials/seo.blade.php` | Titre, description, canonical, hreflang FR/EN, Open Graph avec image de partage 1200 × 630 par langue, balises de vérification Google et Bing. |
| Données structurées | `partials/jsonld-business`, `site/services/show`, `site/faq`, `site/blog/show`, `page-hero` | LocalBusiness / ElectricalContractor (Kinshasa), WebSite, Service, FAQPage, BlogPosting, BreadcrumbList. |
| Sitemap et robots | `SeoController` | `/sitemap.xml` avec les deux langues, `/robots.txt` qui bloque l'indexation hors production. |
| Statistiques | `App\Services\VisitStats`, back-office « Suivi du site → Statistiques » | Compteurs par jour (page, source, appareil, langue), sans cookie, sans IP, sans identifiant. Robots, équipe connectée, Do Not Track et GPC exclus. |
| Santé | `/sante` (public, JSON), back-office « Suivi du site → Santé du site » | Base de données, cache, stockage, disque, erreurs des 24 h, e-mails, configuration. HTTP 503 si la base ou le stockage tombe. |
| Alertes d'erreur | `App\Services\ErrorAlert` | E-mail à `ALERT_EMAIL` pour chaque erreur en production, une fois par heure par erreur, dix par heure au maximum. |
| Surveillance | `.github/workflows/surveillance.yml` | Toutes les 30 min : `/sante`, pages clés, robots, sitemap, redirection www, certificat HTTPS. Un échec envoie un e-mail GitHub. |

Images de partage : `node scripts/make_og_images.js "$(pwd)"` les régénère depuis le logo.

## À faire une fois par la direction (hors code)

1. **Google Search Console** : ajouter la propriété « Domaine » `elecinfo.pro` (vérification par enregistrement TXT dans la zone DNS OVH) ou la propriété « Préfixe d'URL » `https://www.elecinfo.pro/` avec la méthode « balise HTML » : copier le code dans la variable GitHub `GOOGLE_SITE_VERIFICATION`, puis redéployer. Soumettre ensuite `https://www.elecinfo.pro/sitemap.xml`.
2. **Bing Webmaster Tools** : importer la propriété depuis Search Console (ou variable `BING_SITE_VERIFICATION`).
3. **Fiche d'établissement Google (Google Business Profile)** : créer la fiche ELECINFO à l'adresse de Kalamu, avec le lien vers le site. C'est le levier principal pour les recherches locales à Kinshasa.
4. **Alertes de surveillance** : vérifier dans github.com/settings/notifications que les échecs de workflows envoient un e-mail. Pour une alerte plus rapide (5 min), créer un moniteur HTTP gratuit (UptimeRobot par exemple) sur `https://www.elecinfo.pro/sante`, qui répond 503 en cas de panne.
5. **Sauvegardes** : OVH garde un historique automatique de la base (console OVHcloud → Hébergements web → Bases de données → Restaurer une sauvegarde ; la date de suppression de chaque sauvegarde y est affichée). Télécharger une sauvegarde une fois par mois et la garder hors d'OVH.
6. **Bandeau de préproduction** : retiré par défaut depuis le 17/12/2026. Pour le réafficher, créer la variable GitHub `APP_PREVIEW_BANNER=true` (Settings → Secrets and variables → Actions → Variables) puis redéployer ; la supprimer ou la mettre à `false` pour le retirer.
7. **Page Cookies** : ajouter dans le back-office le paragraphe sur la mesure d'audience sans cookie (texte proposé dans `database/seeders/content/pages.php`).
