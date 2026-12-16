# Mise en ligne sur OVH (hébergement web Pro)

> Rien n'est déployé sans l'accord écrit de la direction d'ELECINFO. Ce document décrit la procédure ; il ne déclenche rien.

## 1. Avant la première mise en ligne (à valider par ELECINFO)

- Coordonnées, horaires, RCCM, Id. nat., NIF, taux de TVA et conditions des devis : à vérifier puis saisir dans **Administration → Paramètres**.
- Pages juridiques (mentions légales, confidentialité, CGV, cookies) : marquées « à valider », à relire par un juriste.
- Prix de la grille et prix du simulateur : à saisir par ELECINFO (le simulateur n'affiche pas de budget tant qu'ils sont vides).

## 2. Préparer l'hébergement (espace client OVH)

1. **Version de PHP** : fichier `.ovhconfig` à la racine de l'hébergement avec `app.engine.version=8.3` (ou plus récent) et `environment=production`.
2. **Base MySQL** : créer la base incluse dans l'offre, noter hôte, nom, utilisateur et mot de passe (ils iront seulement dans le `.env` du serveur).
3. **Multisite** : ajouter `elecinfo.cd` et `www.elecinfo.cd` avec comme dossier racine `elecinfo/public` et activer le certificat SSL Let's Encrypt.
4. **SSH** : activer l'utilisateur SSH (inclus dans l'offre Pro).

## 3. DNS chez hosting.cd

Le domaine reste chez hosting.cd. Dans la zone DNS du domaine :

| Type | Nom | Valeur |
| --- | --- | --- |
| A | `elecinfo.cd` | adresse IPv4 de l'hébergement OVH (espace client OVH → Hébergement → Informations générales) |
| AAAA | `elecinfo.cd` | adresse IPv6 indiquée au même endroit |
| CNAME | `www` | `elecinfo.cd.` |

Conserver les enregistrements MX existants si la messagerie `@elecinfo.cd` est hébergée ailleurs. Ajouter les enregistrements SPF/DKIM
du service d'envoi des e-mails choisi pour que les devis n'arrivent pas en indésirables.

## 4. Construire puis envoyer

Sur un poste de travail (pas sur le serveur) :

```bash
git checkout main && git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build
```

Envoyer le dossier (sans `node_modules`, `.env`, `database/database.sqlite`, `storage/logs/*`) dans `~/elecinfo` par SFTP ou `rsync` via SSH.

## 5. Première installation sur le serveur (SSH)

```bash
cd ~/elecinfo
cp .env.example .env      # puis éditer : APP_ENV=production, APP_DEBUG=false, APP_URL=https://www.elecinfo.cd,
                          # DB_CONNECTION=mysql + identifiants, MAIL_*, ADMIN_EMAIL, ADMIN_PASSWORD (temporaire)
php artisan key:generate
php artisan migrate --force --seed     # crée rôles, contenus de départ et le compte super administrateur
php artisan storage:link
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

Puis retirer `ADMIN_PASSWORD` du `.env`, se connecter à `/admin`, changer le mot de passe et activer la double authentification.
`SEED_DEMO` doit rester `false` en production (les données [DÉMO] sont de toute façon refusées en production).

## 6. Mises à jour suivantes

```bash
php artisan down --secret="<jeton-temporaire>"
# envoi des fichiers comme à l'étape 4
php artisan migrate --force
php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan up
```

## 7. Tâches planifiées

Aucune règle métier ne dépend d'un cron. Une tâche horaire optionnelle (`php artisan schedule:run`) peut servir plus tard au nettoyage des sessions.

## 8. Sauvegardes

- OVH sauvegarde automatiquement l'hébergement et la base (voir la rétention de l'offre).
- En plus : export hebdomadaire de la base (`mysqldump`) et du dossier `storage/app/private` (pièces jointes des clients) vers un stockage distinct, chiffré.
- Tester une restauration au moins une fois par trimestre.
