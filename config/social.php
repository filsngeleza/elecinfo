<?php

/*
 * Diffusion automatique sur les réseaux sociaux : un article ou une réalisation publié sur le site
 * est publié aussi sur la page Facebook, le compte Instagram professionnel et la page LinkedIn d'ELECINFO.
 * Un réseau n'est utilisé que si ses identifiants sont renseignés : dans Site web > Réseaux sociaux (enregistrés chiffrés
 * en base) ou dans le .env du serveur, qui a priorité. Jamais dans le dépôt. Voir docs/reseaux-sociaux.md.
 */
return [
    'facebook' => [
        'page_id' => env('FACEBOOK_PAGE_ID'),
        // Jeton d'accès de la PAGE (longue durée), avec pages_manage_posts et pages_read_engagement.
        'page_token' => env('FACEBOOK_PAGE_TOKEN'),
    ],

    // Compte Instagram professionnel relié à la page Facebook : même jeton que la page.
    'instagram' => [
        'account_id' => env('INSTAGRAM_ACCOUNT_ID'),
        'token' => env('INSTAGRAM_TOKEN'), // vide = jeton de la page Facebook
    ],

    'graph_version' => env('META_GRAPH_VERSION', 'v26.0'),

    // Page entreprise LinkedIn : identifiant numérique de l'organisation et jeton w_organization_social.
    'linkedin' => [
        'organization_id' => env('LINKEDIN_ORGANIZATION_ID'),
        'token' => env('LINKEDIN_TOKEN'),
        // Version de l'API (AAAAMM). LinkedIn retire chaque version au bout d'environ un an.
        'version' => env('LINKEDIN_API_VERSION', '202611'),
    ],

    // Nombre maximal de tentatives pour une publication en échec (espacées d'au moins 15 minutes).
    'max_attempts' => 3,
];
