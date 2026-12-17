#!/usr/bin/env bash
# Prépare Roundcube aux couleurs d'ELECINFO (exécuté dans GitHub Actions, jamais sur le serveur).
# Usage : webmail/build.sh <dossier Roundcube extrait>
set -euo pipefail

RC="$1"
HERE="$(cd "$(dirname "$0")" && pwd)"
STYLES="$RC/skins/elastic/styles"

[ -f "$STYLES/styles.less" ] || { echo "Sources LESS du skin Elastic introuvables dans $STYLES" >&2; exit 1; }

# Couleurs et habillage : fichiers de surcharge prévus par le skin Elastic (_variables.less, _styles.less).
cp "$HERE/skin/_variables.less" "$HERE/skin/_styles.less" "$STYLES/"
for f in styles print embed; do
  npx --yes less@4.2.0 --rewrite-urls=all "$STYLES/$f.less" > "$STYLES/$f.min.css"
  cp "$STYLES/$f.min.css" "$STYLES/$f.css"
done
grep -qi '1a8c44' "$STYLES/styles.min.css" || { echo "Couleurs ELECINFO absentes de styles.min.css" >&2; exit 1; }
# Pas de mode sombre : l'habillage ELECINFO reste celui de la charte.
sed -i 's/"dark_mode_support"[[:space:]]*:[[:space:]]*true/"dark_mode_support": false/' "$RC/skins/elastic/meta.json"

# Logos, motif, favicon et page d'accueil vide aux couleurs d'ELECINFO.
mkdir -p "$RC/public_html/elecinfo"
cp "$HERE"/public/* "$RC/public_html/elecinfo/"
for f in "$HERE"/public/logo-*.svg; do cp "$f" "$RC/skins/elastic/images/elecinfo-$(basename "$f")"; done
sed -i 's#^RewriteRule \^favicon\\.ico\$ .*#RewriteRule ^favicon\\.ico$ elecinfo/favicon.ico#' "$RC/public_html/.htaccess"

# Configuration versionnée (sans secret) ; installateur retiré.
cp "$HERE/config.inc.php" "$RC/config/config.inc.php"
rm -rf "$RC/installer" "$RC/public_html/installer"

echo "Roundcube préparé aux couleurs d'ELECINFO."
