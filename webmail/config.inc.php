<?php

/*
 * Webmail ELECINFO (Roundcube), servi à https://www.elecinfo.pro/webmail/ : configuration versionnée, sans aucun secret.
 * La clé de chiffrement des sessions et l'accès à la base sont dans ~/elecinfo-shared/webmail.php
 * (droits 600), écrit une seule fois sur le serveur par webmail/remote-install.sh.
 */

$config = [];

// Boîtes @elecinfo.pro hébergées chez OVHcloud (MX Plan).
$config['imap_host'] = 'ssl://ssl0.ovh.net:993';
$config['smtp_host'] = 'ssl://ssl0.ovh.net:465';
$config['smtp_user'] = '%u';
$config['smtp_pass'] = '%p';
$config['username_domain'] = 'elecinfo.pro';   // « contact » suffit pour se connecter
$config['mail_domain'] = 'elecinfo.pro';

// Marque ELECINFO.
$config['product_name'] = 'Webmail ELECINFO';
$config['display_product_info'] = 0;
$config['skin'] = 'elastic';
$config['skin_logo'] = [
    // Adresses complètes : Roundcube ne réécrit pas une URL absolue (un chemin commençant par / est résolu dans le skin).
    'elastic:login' => 'https://www.elecinfo.pro/webmail/elecinfo/logo-connexion-fond-sombre.svg',
    'elastic:*[small]' => 'https://www.elecinfo.pro/webmail/elecinfo/logo-menu-petit.svg',
    'elastic:*' => 'https://www.elecinfo.pro/webmail/elecinfo/logo-menu.svg',
    '[print]' => 'https://www.elecinfo.pro/webmail/elecinfo/logo-connexion.svg',
];
// Fichiers statiques (styles, scripts, images) servis directement par Apache depuis public/webmail/assets :
// sur OVH, leur envoi par static.php est coupé (ERR_HTTP2_PROTOCOL_ERROR).
$config['assets_path'] = '/webmail/assets';
$config['blankpage_url'] = '/webmail/elecinfo/vide.html';
$config['support_url'] = 'https://www.elecinfo.pro/fr/messagerie';
$config['language'] = 'fr_FR';
$config['date_format'] = 'd/m/Y';
$config['time_format'] = 'H:i';
$config['timezone'] = 'Africa/Kinshasa';

// Sécurité.
$config['force_https'] = true;
$config['use_https'] = true;
$config['login_rate_limit'] = 3;
$config['session_lifetime'] = 30;
$config['ip_check'] = false;   // réseaux mobiles : l'adresse IP change souvent en cours de session
$config['enable_installer'] = false;
$config['x_frame_options'] = 'sameorigin';
$config['cipher_method'] = 'AES-256-CBC';
$config['useragent'] = 'Webmail ELECINFO';
$config['identities_level'] = 1;   // chacun signe avec sa propre adresse, sans en ajouter d'autres

// Tables Roundcube dans la base MySQL du site, préfixées pour ne jamais toucher aux tables de l'application.
$config['db_prefix'] = 'rc_';

$config['log_dir'] = RCUBE_INSTALL_PATH.'logs/';
$config['temp_dir'] = RCUBE_INSTALL_PATH.'temp/';

$config['plugins'] = ['archive', 'zipdownload', 'markasjunk', 'newmail_notifier'];

// Secrets propres au serveur (db_dsnw, des_key) : jamais dans le dépôt.
$secrets = __DIR__.'/../../elecinfo-shared/webmail.php';
if (is_readable($secrets)) {
    require $secrets;
}
