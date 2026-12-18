# Publication automatique sur les réseaux sociaux

Quand un **article** (Actualités) ou une **réalisation / un projet** est publié sur le site, il est publié automatiquement
sur les réseaux sociaux d'ELECINFO :

| Réseau | Ce qui est publié |
|---|---|
| **Facebook** (page) | Le texte, les hashtags et le lien vers la page du site. Facebook affiche automatiquement l'image et le titre de la page. |
| **Instagram** (compte professionnel) | La photo du contenu, le texte, l'adresse de la page et les hashtags. Sans photo, rien n'est publié sur Instagram (Instagram l'exige). |
| **LinkedIn** (page entreprise) | Le texte, les hashtags et une carte « lien » vers la page du site. |

## Règles

- La publication part **dès que le contenu est visible sur le site** : juste après l'enregistrement, ou à la date de
  publication programmée (vérifiée à chaque visite du site, au plus toutes les 5 minutes, et par la tâche horaire
  `php artisan elecinfo:social`). Aucun processus permanent n'est nécessaire (hébergement OVH Pro).
- **Une seule fois par réseau** : corriger un article déjà diffusé ne le republie pas.
- Dans chaque article ou réalisation, la section **Réseaux sociaux** permet de décocher la diffusion ou d'écrire un
  texte propre aux réseaux (sinon : titre + extrait/résumé).
- Les contenus déjà en ligne avant le raccordement d'un réseau ne sont **pas** publiés rétroactivement.
- Les exemples fictifs `[DÉMO]` ne sont **jamais** diffusés.
- En cas d'échec (jeton expiré, réseau indisponible), 3 tentatives espacées d'au moins 15 minutes ; ensuite le bouton
  **Réessayer** est dans *Site web > Diffusions réseaux sociaux*, avec le motif de l'échec.

## Réglages (Site web > Réseaux sociaux)

- Activer / suspendre chaque réseau, hashtags ajoutés à chaque publication, langue des publications.
- **Comptes reliés** (réservé aux administrateurs) : identifiants et jetons. Les jetons sont enregistrés chiffrés et ne
  sont jamais réaffichés. Ils peuvent aussi être mis dans le `.env` du serveur (`FACEBOOK_PAGE_ID`, `FACEBOOK_PAGE_TOKEN`,
  `INSTAGRAM_ACCOUNT_ID`, `INSTAGRAM_TOKEN`, `LINKEDIN_ORGANIZATION_ID`, `LINKEDIN_TOKEN`), qui a alors priorité.

## Obtenir les identifiants

### Facebook et Instagram (Meta)

Prérequis : être administrateur de la page Facebook d'ELECINFO ; pour Instagram, un compte **professionnel** relié à
cette page (Instagram > Paramètres > Type de compte ; puis page Facebook > Paramètres > Comptes liés).

1. Sur <https://developers.facebook.com>, créer une application de type **Entreprise** (« Business »).
2. Ajouter les produits / cas d'usage permettant de gérer une page et de publier sur Instagram, puis demander les
   autorisations `pages_show_list`, `pages_read_engagement`, `pages_manage_posts`, et pour Instagram
   `instagram_basic` et `instagram_content_publish`. Tant que l'application n'est pas validée par Meta, elle
   fonctionne pour les administrateurs de l'application, ce qui suffit pour publier sur sa propre page.
3. Dans l'**Explorateur de l'API Graph**, générer un jeton utilisateur avec ces autorisations, puis l'échanger contre un
   jeton **longue durée** (outil « Débogueur d'accès » > *Étendre le jeton d'accès*).
4. Avec ce jeton longue durée, appeler `GET /me/accounts` : la ligne de la page donne son **id** (identifiant de la
   page) et son **access_token** (jeton de la page, sans date d'expiration).
5. Pour Instagram : `GET /{id-de-la-page}?fields=instagram_business_account` donne l'**identifiant du compte Instagram**.
   Le jeton Instagram est le même que celui de la page (laisser le champ vide).

### LinkedIn

Prérequis : être super administrateur de la page entreprise ELECINFO sur LinkedIn.

1. Sur <https://www.linkedin.com/developers/apps>, créer une application associée à la page ELECINFO.
2. Demander l'accès au produit **Community Management API** (validation par LinkedIn), qui donne l'autorisation
   `w_organization_social`.
3. Générer un jeton (onglet *Auth* > *OAuth 2.0 tools*) avec `w_organization_social`.
4. L'**identifiant de l'organisation** est le nombre dans l'adresse de l'administration de la page
   (`linkedin.com/company/123456789/admin`).

Le jeton LinkedIn **expire au bout de 60 jours** : le renouveler dans *Comptes reliés* (un échec « jeton expiré »
apparaît dans le journal des diffusions). La version de l'API LinkedIn (`LINKEDIN_API_VERSION`, format AAAAMM) doit
être mise à jour environ une fois par an.

## Hors périmètre

- **X (Twitter)** : la publication par API est payante. **TikTok** : vidéo uniquement. **Chaînes WhatsApp** : pas d'API
  de publication. Ces réseaux peuvent être ajoutés plus tard (une classe dans `app/Social`).
