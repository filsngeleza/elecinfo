<?php

/*
 * Communication (M17). SMS et WhatsApp sont désactivés par défaut : aucun abonnement n'est souscrit.
 * Tant qu'un canal est désactivé, les messages prévus sont journalisés comme « non envoyés (canal désactivé) ».
 * Les identifiants vont uniquement dans le .env du serveur, jamais dans le dépôt.
 */
return [
    'sms' => [
        'enabled' => (bool) env('SMS_ENABLED', false),
        // Pilote du fournisseur local, à brancher quand ELECINFO l'aura choisi. « log » n'envoie rien.
        'driver' => env('SMS_DRIVER', 'log'),
        'sender' => env('SMS_SENDER', 'ELECINFO'),
    ],

    // WhatsApp Business via l'API Cloud officielle de Meta : modèles approuvés et opt-in du client obligatoires.
    'whatsapp' => [
        'enabled' => (bool) env('WHATSAPP_ENABLED', false),
        'token' => env('WHATSAPP_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'api_version' => env('WHATSAPP_API_VERSION', 'v21.0'),
    ],

    // Relances de factures échues : jours après l'échéance (modifiable dans Paramètres).
    'dunning_days' => '1,15,30',

    // Rappel de rendez-vous : heures avant l'intervention.
    'reminder_hours' => 24,

    // Campagnes : nombre maximal d'envois par passage (hébergement mutualisé, pas de file d'attente).
    'campaign_batch' => 100,
];
