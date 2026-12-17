# Mise en ligne sur OVH (hébergement web Pro)

> Rien n'est déployé sans l'accord écrit de la direction d'ELECINFO. Ce document décrit la procédure ; il ne déclenche rien.

## 1. Avant la première mise en ligne (à valider par ELECINFO)

- Coordonnées, horaires, RCCM, Id. nat., NIF, taux de TVA et conditions des devis : à vérifier puis saisir dans **Administration → Paramètres**.
- Pages juridiques (mentions légales, confidentialité, CGV, cookies) : marquées « à valider », à relire par un juriste.
- Prix de la grille et prix du simulateur : à saisir par ELECINFO (le simulateur n'affiche pas de budget tant qu'ils sont vides).

## 2. Préparer l'hébergement (espace client OVH)

Hébergement : offre Pro `elecind.cluster130.hosting.ovh.net`, domaines `elecinfo.pro` et `www.elecinfo.pro` déjà rattachés.

1. **Version de PHP** : fichier `.ovhconfig` à la racine de l'hébergement avec `app.engine.version=8.3` (ou plus récent) et `environment=production`.
2. **Base MySQL** : créer la base incluse dans l'offre, noter hôte, nom, utilisateur et mot de passe (ils iront seulement dans le `.env` du serveur).
3. **Multisite** : `elecinfo.pro` et `www.elecinfo.pro` (domaine commandé avec l'hébergement) : régler leur dossier racine sur `elecinfo/public` et activer le certificat SSL Let's Encrypt.
4. **SSH** : activer l'utilisateur SSH (inclus dans l'offre Pro).

## 3. Domaine elecinfo.pro et e-mails

Le domaine `elecinfo.pro` est enregistré chez OVH avec l'hébergement : la zone DNS est gérée par OVH et pointe déjà vers
l'hébergement. Il suffit de vérifier dans **Noms de domaine → elecinfo.pro → Zone DNS** que :

| Type | Nom | Valeur |
| --- | --- | --- |
| A | `elecinfo.pro` | adresse IPv4 de l'hébergement (Hébergement → Informations générales) |
| CNAME ou A | `www` | `elecinfo.pro.` ou la même adresse IPv4 |
| MX | `elecinfo.pro` | serveurs de messagerie OVH (créés automatiquement) |

E-mails : créer la boîte `contact@elecinfo.pro` dans **Hébergement → E-mails**, puis renseigner `MAIL_*` dans le `.env` du serveur
(SMTP OVH `ssl0.ovh.net`, port 465). Ajouter un enregistrement SPF (`v=spf1 include:mx.ovh.com ~all`) et activer DKIM
pour que les devis n'arrivent pas dans les indésirables.

Si l'ancien domaine `elecinfo.cd` reste actif, le faire rediriger (301) vers `https://www.elecinfo.pro`.

## 4. Mise en ligne automatique (GitHub Actions)

Le workflow `.github/workflows/deploy.yml` (« Déploiement OVH ») se lance **à la main** depuis l'onglet Actions du dépôt,
sur la branche `main`, en tapant `DEPLOYER`. Il :

1. vérifie les migrations sur MySQL 8.4 ;
2. construit l'application (dépendances de production, feuilles de style) ;
3. envoie les fichiers dans `~/elecinfo` par SSH (sans `.env`, `storage`, ni tests) ;
4. exécute `deploy/remote-deploy.sh` sur le serveur : `.env` écrit avec les droits 600, clé d'application générée une seule fois
   sur le serveur (`~/elecinfo-shared/app_key`), migrations, données de départ et premier administrateur à la première installation,
   dossier des fichiers publics, caches.

Fichiers publics (images de la médiathèque, documents publiés) : en production ils sont rangés directement dans
`~/elecinfo/public/storage` (`PUBLIC_DISK_IN_WEBROOT=true`), car Apache sur OVH mutualisé refuse de suivre le lien symbolique
habituel de Laravel (`public/storage` vers `storage/app/public`) et répond 403. Ce dossier n'est jamais écrasé par l'envoi des
fichiers. Les pièces privées restent dans `storage/app/private`, hors du web.

Secrets à créer par ELECINFO dans **GitHub → Settings → Secrets and variables → Actions** (jamais dans le code ni dans un message) :

| Secret | Contenu |
| --- | --- |
| `OVH_SSH_PASSWORD` | mot de passe de l'utilisateur FTP/SSH `elecind` |
| `DB_PASSWORD` | mot de passe de la base `elecindapprdc123` (sans apostrophe) |
| `MAIL_PASSWORD` | mot de passe de `contact@elecinfo.pro` (facultatif) |
| `ADMIN_PASSWORD` | mot de passe temporaire du super administrateur : tant que ce secret existe, chaque déploiement crée le compte ou **réinitialise** son mot de passe (`php artisan elecinfo:admin`). À supprimer dès la connexion réussie. |

Après la première installation : se connecter à `/admin`, changer le mot de passe, activer la double authentification,
puis supprimer le secret `ADMIN_PASSWORD`. Chaque mise à jour se fait en relançant le même workflow (mode maintenance pendant l'envoi).

Base de données : hôte `elecindapprdc123.mysql.db`, base et utilisateur `elecindapprdc123`.

## 5. Tâches planifiées

Aucune règle métier ne dépend d'un cron. Une tâche horaire optionnelle (`php artisan schedule:run`) peut servir plus tard au nettoyage des sessions.

## 6. Sauvegardes

- OVH sauvegarde automatiquement l'hébergement et la base (voir la rétention de l'offre).
- En plus : export hebdomadaire de la base (`mysqldump`) et du dossier `storage/app/private` (pièces jointes des clients) vers un stockage distinct, chiffré.
- Tester une restauration au moins une fois par trimestre.

## Contenus de démonstration

À la demande de la direction, le site peut afficher des contenus de démonstration en attendant les contenus réels :
grille de prix, matériel avec prix, réalisations et projets, articles, prix du simulateur solaire.
Tout est fictif, titré « [DÉMO] » et signalé sur le site par le badge « Exemple fictif (démo) ».
Aucun client, partenaire, témoignage ni logo n'est inventé.

- Au lancement du workflow, le champ **Contenus de démonstration** propose `inchangés` (par défaut), `charger` ou `retirer`.
- `retirer` supprime d'un coup tout ce qui a été chargé. Les prix du simulateur ne sont retirés que s'ils n'ont pas été modifiés depuis
  (un prix réel saisi dans Paramètres est conservé).
- En local : `php artisan elecinfo:demo charger` ou `php artisan elecinfo:demo retirer`.
