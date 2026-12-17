#!/usr/bin/env bash
# Exécuté SUR le serveur OVH par le workflow « Webmail ELECINFO », après l'envoi des fichiers dans ~/webmail.
# Écrit une seule fois ~/elecinfo-shared/webmail.php (droits 600) : clé de chiffrement générée ici et accès
# à la base MySQL du site (lus dans ~/elecinfo/.env). Rien n'est affiché dans les journaux.
set -euo pipefail

WEBMAIL="$HOME/webmail"
SHARED="$HOME/elecinfo-shared"
PHP_BIN="${PHP_BIN:-/usr/local/php8.4/bin/php}"
[ -x "$PHP_BIN" ] || PHP_BIN="$(command -v php)"

cd "$WEBMAIL"
mkdir -p logs temp
chmod 700 logs temp

if [ ! -s "$SHARED/webmail.php" ]; then
  umask 077
  "$PHP_BIN" -r '
    require getenv("HOME")."/elecinfo/vendor/autoload.php";
    $env = Dotenv\Dotenv::parse(file_get_contents(getenv("HOME")."/elecinfo/.env"));
    foreach (["DB_HOST", "DB_DATABASE", "DB_USERNAME", "DB_PASSWORD"] as $k) {
        if (empty($env[$k])) { fwrite(STDERR, "Valeur $k absente de ~/elecinfo/.env\n"); exit(1); }
    }
    $dsn = sprintf("mysql://%s:%s@%s/%s", rawurlencode($env["DB_USERNAME"]), rawurlencode($env["DB_PASSWORD"]),
        $env["DB_HOST"], rawurlencode($env["DB_DATABASE"]));
    $key = substr(bin2hex(random_bytes(32)), 0, 32);
    file_put_contents(getenv("HOME")."/elecinfo-shared/webmail.php",
        "<?php\n\$config[\"db_dsnw\"] = ".var_export($dsn, true).";\n\$config[\"des_key\"] = ".var_export($key, true).";\n");
  '
  chmod 600 "$SHARED/webmail.php"
  umask 022
  echo "Configuration privée du webmail créée."
fi

# Tables Roundcube (préfixe rc_) : création la première fois, mise à jour ensuite.
if [ ! -f "$SHARED/webmail-installed" ]; then
  "$PHP_BIN" bin/initdb.sh --dir="$WEBMAIL/SQL"
  date -u +%FT%TZ > "$SHARED/webmail-installed"
  echo "Tables du webmail créées."
else
  "$PHP_BIN" bin/updatedb.sh --package=roundcube --dir="$WEBMAIL/SQL"
fi

# Point d'entrée public : copie de public_html dans le site (dossier réel, OVH refuse les liens symboliques),
# avec le chemin d'installation absolu à la place de « __DIR__ . '/..' ». Le reste du code reste hors du web.
ENTRY="$HOME/elecinfo/public/webmail"
rm -rf "$ENTRY.new"
cp -R "$WEBMAIL/public_html" "$ENTRY.new"
grep -rl "__DIR__ . '/.." "$ENTRY.new" --include='*.php' | while read -r f; do
  sed -i "s#__DIR__ . '/..#'$WEBMAIL#g" "$f"
done
if grep -rq "__DIR__ . '/.." "$ENTRY.new" --include='*.php'; then echo "Chemins non remplacés dans le point d'entrée" >&2; exit 1; fi
# Fichiers statiques copiés en vrais fichiers (voir assets_path dans config.inc.php).
mkdir -p "$ENTRY.new/assets"
( cd "$WEBMAIL" && find skins plugins program/js program/resources -type f \( \
    -name '*.css' -o -name '*.js' -o -name '*.map' -o -name '*.png' -o -name '*.gif' -o -name '*.jpg' -o -name '*.jpeg' \
    -o -name '*.svg' -o -name '*.ico' -o -name '*.webp' -o -name '*.avif' -o -name '*.woff' -o -name '*.woff2' \
    -o -name '*.ttf' -o -name '*.eot' -o -name '*.mp3' -o -name '*.wav' -o -name '*.json' -o -name '*.html' -o -name '*.txt' \
  \) -exec cp --parents {} "$ENTRY.new/assets/" \; )
chmod -R u+rwX,go+rX "$ENTRY.new"
rm -rf "$ENTRY"
mv "$ENTRY.new" "$ENTRY"

echo "Webmail ELECINFO installé : https://www.elecinfo.pro/webmail/"
