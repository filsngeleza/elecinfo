#!/usr/bin/env bash
# Exécuté SUR le serveur OVH par le workflow « Déploiement OVH ».
# Les fichiers de l'application sont déjà envoyés dans ~/elecinfo.
# Le fichier ~/elecinfo-shared/env.deploy (droits 600) contient la configuration sans APP_KEY,
# et ~/elecinfo-shared/admin.env (facultatif, droits 600) les identifiants du premier administrateur.
# Aucun secret n'est écrit dans le dépôt ni affiché dans les journaux.
set -euo pipefail

APP_DIR="$HOME/elecinfo"
SHARED="$HOME/elecinfo-shared"
PHP_BIN="${PHP_BIN:-/usr/local/php8.4/bin/php}"
[ -x "$PHP_BIN" ] || PHP_BIN="$(command -v php)"
umask 077

cd "$APP_DIR"
echo "PHP : $("$PHP_BIN" -r 'echo PHP_VERSION;')"

# Clé de l'application : générée une seule fois sur le serveur, jamais transmise.
if [ ! -s "$SHARED/app_key" ]; then
  echo "base64:$(head -c 32 /dev/urandom | base64)" > "$SHARED/app_key"
  echo "Clé d'application générée."
fi

{ cat "$SHARED/env.deploy"; echo "APP_KEY=$(cat "$SHARED/app_key")"; } > .env
chmod 600 .env
rm -f "$SHARED/env.deploy"

# Dossiers d'exécution (exclus de l'envoi).
mkdir -p storage/app/public storage/app/private storage/app/dompdf \
  storage/framework/cache/data storage/framework/sessions storage/framework/views \
  storage/logs bootstrap/cache
umask 022
chmod -R u+rwX,go+rX storage bootstrap/cache

# Fichiers publics (images, documents publiés) : dossier réel public/storage, sans lien symbolique,
# car Apache sur OVH mutualisé refuse de suivre public/storage -> storage/app/public (erreur 403).
# Migration unique : l'ancien lien est remplacé par un dossier contenant une copie des fichiers.
if [ -L public/storage ]; then
  rm public/storage
  mkdir -p public/storage
  cp -a storage/app/public/. public/storage/
  echo "Fichiers publics déplacés dans public/storage."
fi
mkdir -p public/storage
chmod -R u+rwX,go+rX public/storage
chmod 600 .env

# Pas de cache:clear ici : le cache est en base et ses tables peuvent ne pas exister avant la migration.
"$PHP_BIN" artisan config:clear
"$PHP_BIN" artisan route:clear
"$PHP_BIN" artisan view:clear

FIRST_INSTALL=0
[ -f "$SHARED/installed" ] || FIRST_INSTALL=1

"$PHP_BIN" artisan migrate --force
# Recense les textes des pages publiques modifiables dans « Site web > Textes du site ».
"$PHP_BIN" artisan elecinfo:textes || echo "Recensement des textes du site : échec (non bloquant)."
if [ "$FIRST_INSTALL" = 0 ]; then
  "$PHP_BIN" artisan elecinfo:permissions
fi

if [ "$FIRST_INSTALL" = 1 ]; then
  "$PHP_BIN" artisan db:seed --force
  date -u +%FT%TZ > "$SHARED/installed"
  echo "Première installation : rôles et contenus de départ créés."
fi

# Compte super administrateur : créé ou réinitialisé à chaque déploiement où le secret ADMIN_PASSWORD existe.
if [ -s "$SHARED/admin.env" ]; then
  ( set -a; . "$SHARED/admin.env"; set +a; "$PHP_BIN" artisan elecinfo:admin )
fi
rm -f "$SHARED/admin.env"

# Contenus de démonstration : chargés ou retirés seulement si on l'a choisi au lancement du déploiement.
if [ -s "$SHARED/demo.action" ]; then
  DEMO_ACTION="$(tr -cd 'a-z' < "$SHARED/demo.action")"
  rm -f "$SHARED/demo.action"
  case "$DEMO_ACTION" in
    charger|retirer) "$PHP_BIN" artisan elecinfo:demo "$DEMO_ACTION" --force ;;
  esac
fi


"$PHP_BIN" artisan cache:clear
"$PHP_BIN" artisan config:cache
"$PHP_BIN" artisan route:cache
"$PHP_BIN" artisan view:cache
"$PHP_BIN" artisan up >/dev/null 2>&1 || true

echo "Déploiement terminé."
