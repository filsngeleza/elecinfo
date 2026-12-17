# Webmail ELECINFO (www.elecinfo.pro/webmail)

Webmail [Roundcube](https://roundcube.net) (logiciel libre, gratuit) installé sur l'hébergement OVH Web Pro, aux couleurs
d'ELECINFO : logo, couleurs de la charte, page de connexion sur fond vert, favicon, nom « Webmail ELECINFO ».
Il lit les boîtes @elecinfo.pro hébergées chez OVHcloud (MX Plan) : aucune boîte n'est déplacée, aucun abonnement n'est ajouté.

## Mise en place

GitHub → Actions → **Webmail ELECINFO** → *Run workflow* → taper `INSTALLER`. Aucun réglage n'est nécessaire chez OVH :
le webmail est servi par le site, à l'adresse **https://www.elecinfo.pro/webmail/**.

Le code de Roundcube (configuration, journaux, fichiers temporaires) est dans `~/webmail`, hors du web. Seul le point
d'entrée public (`public_html` de Roundcube) est copié dans `~/elecinfo/public/webmail`, avec le chemin d'installation absolu,
car OVH refuse les liens symboliques. Le déploiement du site ne touche jamais ce dossier (exclu de l'envoi).

## Ce que fait le workflow

- télécharge la version de Roundcube fixée dans `.github/workflows/webmail.yml` et vérifie son empreinte SHA-256 publiée sur GitHub ;
- applique l'habillage (`webmail/build.sh`) : variables de couleur et styles du skin Elastic (`webmail/skin/`), logos (`webmail/public/`),
  configuration sans secret (`webmail/config.inc.php`), suppression de l'installateur ;
- envoie les fichiers dans `~/webmail`, publie le point d'entrée dans `~/elecinfo/public/webmail` et exécute `webmail/remote-install.sh` : la clé de chiffrement est générée sur le serveur et
  l'accès à la base est lu dans `~/elecinfo/.env`, puis écrits dans `~/elecinfo-shared/webmail.php` (droits 600) ; les tables
  Roundcube sont créées avec le préfixe `rc_` dans la base du site (aucune table de l'application n'est touchée).

## Connexion

Adresse complète ou simplement l'identifiant (`contact` = `contact@elecinfo.pro`), avec le mot de passe de la boîte défini chez OVH.
Serveurs : IMAP `ssl0.ovh.net:993`, SMTP `ssl0.ovh.net:465`.

## Mises à jour de sécurité

Roundcube publie régulièrement des correctifs de sécurité (https://roundcube.net/news). Pour mettre à jour : modifier
`ROUNDCUBE_VERSION` dans `.github/workflows/webmail.yml`, puis relancer le workflow avec `INSTALLER`. Les tables sont mises à jour
automatiquement.

## Retirer le webmail

Supprimer les dossiers `~/elecinfo/public/webmail` et `~/webmail`, puis le fichier `~/elecinfo-shared/webmail.php`.
