<?php

use App\Payments\Gateways\SandboxGateway;

/*
 * Paiements en ligne (M09). Désactivés par défaut : aucun prestataire n'est souscrit.
 * Un prestataire = un adaptateur (App\Payments\Gateways\*) qui implémente App\Payments\PaymentGateway.
 * Les clés d'un prestataire ne sont jamais dans le dépôt : elles viennent des variables d'environnement.
 */
return [
    // Interrupteur général. Tant qu'il est à false, la page de paiement n'affiche que les instructions (virement, mobile money, espèces).
    'enabled' => (bool) env('PAYMENTS_ENABLED', false),

    // Prestataire actif. « sandbox » est un simulateur local, refusé en production.
    'gateway' => env('PAYMENTS_GATEWAY', 'sandbox'),

    'gateways' => [
        'sandbox' => SandboxGateway::class,
    ],

    // Opérateurs mobile money proposés au client (selon l'agrégateur retenu).
    'mobile_operators' => [
        'airtel' => 'Airtel Money',
        'mpesa' => 'M-Pesa (Vodacom)',
        'orange' => 'Orange Money',
        'afrimoney' => 'Afrimoney',
    ],

    // Durée de validité d'un lien de paiement envoyé au client.
    'link_days' => 30,

    // Simulateur : secret de signature des notifications. Vide = dérivé de APP_KEY (jamais écrit dans le dépôt).
    'sandbox_secret' => env('PAYMENTS_SANDBOX_SECRET'),
];
