<?php

/*
 * Paramètres métier ELECINFO.
 * Les coordonnées sont celles transmises par la direction ; elles doivent être
 * vérifiées avant la mise en production (cahier des charges, section « À valider »).
 * Elles sont modifiables dans le back-office (Paramètres) sans déploiement.
 */
return [
    'company' => [
        'name' => 'ELECINFO',
        'tagline' => ['fr' => "L'énergie qui fonctionne", 'en' => 'Energy that works'],
        'descriptor' => ['fr' => 'Énergie · Électricité · Technologies', 'en' => 'Energy · Electrical · Technology'],
        'address' => '41, avenue Baobab, quartier Kauka, commune de Kalamu',
        'city' => 'Kinshasa',
        'country' => 'République démocratique du Congo',
        'country_code' => 'CD',
        'phones' => ['+243 816 861 600', '+243 976 535 538'],
        'whatsapp' => '+243816861600',
        'email' => 'contact@elecinfo.pro',         // adresse professionnelle (domaine elecinfo.pro, boîte à créer chez OVH avant la mise en ligne)
        'email_alt' => 'elecinfo@gmail.com',       // adresse utilisée sur les devis actuels
        'website' => 'https://www.elecinfo.pro',
        'rccm' => 'KNG/RCCM/22 B-01304', // source : devis ELECINFO n° 000571 du 16/11/2026
        'id_nat' => '01-F4300-N03707F',
        'nif' => null, // absent du devis n° 000571 : à fournir
        'opening_hours' => ['fr' => 'Lundi au vendredi, 8 h à 17 h ; samedi, 8 h à 13 h (à confirmer)', 'en' => 'Monday to Friday, 8 am to 5 pm; Saturday, 8 am to 1 pm (to be confirmed)'],
    ],

    // Signature du concepteur du site en bas de page, modifiable dans le back-office (Paramètres).
    'credit' => [
        'hidden' => false,
        'label_fr' => 'Développé par',
        'label_en' => 'Developed by',
        'name' => 'CINEFILM',
        'url' => 'http://cinefilm.pro',
    ],

    // Destinataire des alertes d'erreur du site (production uniquement). Vide = pas d'alerte.
    'alerts' => [
        'email' => env('ALERT_EMAIL'),
        'cache_store' => 'file', // compteur anti-avalanche indépendant de la base de données
    ],

    'locales' => ['fr' => 'Français', 'en' => 'English'],
    'default_locale' => 'fr',
    'timezone' => 'Africa/Kinshasa',
    'currencies' => ['USD', 'CDF'],
    'default_currency' => 'USD',

    // Domaines d'activité (clé stable => libellés). Ils pilotent les services, les formulaires de devis et le CRM.
    'domains' => [
        'informatique' => ['fr' => 'Informatique et transformation digitale', 'en' => 'IT and digital transformation', 'short' => ['fr' => 'Informatique', 'en' => 'IT'], 'icon' => 'monitor-smartphone'],
        'electricite' => ['fr' => 'Électricité', 'en' => 'Electrical engineering', 'short' => ['fr' => 'Électricité', 'en' => 'Electrical'], 'icon' => 'zap'],
        'solaire' => ['fr' => 'Énergie solaire et renouvelable', 'en' => 'Solar and renewable energy', 'short' => ['fr' => 'Énergie solaire', 'en' => 'Solar energy'], 'icon' => 'sun'],
        'electronique' => ['fr' => 'Électronique', 'en' => 'Electronics', 'short' => ['fr' => 'Électronique', 'en' => 'Electronics'], 'icon' => 'cpu'],
        'automatisation' => ['fr' => 'Automatisation et domotique', 'en' => 'Automation and smart buildings', 'short' => ['fr' => 'Automatisation', 'en' => 'Automation'], 'icon' => 'house-wifi'],
        'maintenance' => ['fr' => 'Maintenance et dépannage', 'en' => 'Maintenance and repair', 'short' => ['fr' => 'Maintenance', 'en' => 'Maintenance'], 'icon' => 'wrench'],
        'conseil' => ['fr' => 'Conseil et accompagnement technique', 'en' => 'Technical consulting', 'short' => ['fr' => 'Conseil', 'en' => 'Consulting'], 'icon' => 'clipboard-check'],
        'commerce' => ['fr' => 'Vente de matériel', 'en' => 'Equipment sales', 'short' => ['fr' => 'Matériel', 'en' => 'Equipment'], 'icon' => 'package'],
    ],

    // Hypothèses du simulateur solaire, modifiables dans le back-office.
    'solar' => [
        'peak_sun_hours' => 4.5,      // Ensoleillement moyen retenu pour Kinshasa (kWh/m²/jour), hypothèse à valider par l'ingénieur.
        'losses' => 0.25,             // Pertes globales (câbles, température, poussière, régulateur).
        'inverter_efficiency' => 0.92,
        'surge_factor' => 1.25,       // Marge de démarrage des moteurs et compresseurs.
        'simultaneity' => 0.8,        // Part des appareils utilisés en même temps.
        'panel_wp' => 450,
        'battery_types' => [
            'lithium' => ['dod' => 0.9, 'label' => ['fr' => 'Lithium (LiFePO4)', 'en' => 'Lithium (LiFePO4)']],
            'agm' => ['dod' => 0.5, 'label' => ['fr' => 'Plomb AGM / gel', 'en' => 'Lead-acid AGM / gel']],
        ],
        'inverter_sizes_kva' => [1, 1.5, 2, 3, 3.5, 5, 6, 8, 10, 12, 15, 20, 30],
        // Prix indicatifs (USD) : laissés vides tant que la direction ne les a pas validés. Vides = aucune estimation affichée.
        'price_per_wp' => null,
        'price_per_kwh_battery' => null,
        'price_per_kva_inverter' => null,
    ],

    'uploads' => [
        'max_kb' => 10240,
        'max_files' => 5,
        'mimes' => ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
    ],

    // Montant HT au-delà duquel un devis doit être validé par un responsable différent de son auteur.
    'quote_approval_threshold' => 5000,
    'quote_max_discount_without_approval' => 10,
    'quote_validity_days' => 30,
    'quote_deposit_pct' => 60,
    // Garanties imprimées sur les devis solaires. null = « selon le fabricant » (durée reportée de la fiche technique remise).
    'warranties' => ['panels' => null, 'inverter' => null, 'batteries' => null, 'workmanship' => '12 mois'],
    // Coordonnées de règlement imprimées sur les devis (vides = bloc masqué). À saisir dans Paramètres.
    'payment' => ['bank' => null, 'mobile_money' => null], // acompte à la commande, affiché dans l'échéancier du devis
    'vat_rate' => 0, // Les devis actuels d'ELECINFO (n° 000571) ne facturent pas de TVA. Si l'entreprise devient assujettie : 16 % (taux RDC), à régler dans Paramètres.
    'invoice_payment_days' => 30, // échéance par défaut d'une facture, en jours après l'émission
    'vat_validated_by' => null, // nom de l'expert-comptable (RDC) qui a validé le taux et les règles de TVA ; vide = avertissement dans Factures
    'quote_terms' => "Validité : 30 jours à compter de la date d'émission. Prix et disponibilité du matériel garantis pendant cette période.\n"
        ."Paiement : 60 % d'acompte à la commande, 40 % à la mise en service. Fourniture seule : 100 % à la commande. Prix en USD, payables en USD ou en CDF au taux du jour du paiement.\n"
        ."Délais : à compter de la réception de l'acompte et de l'accès au site ; confirmés par écrit à la commande.\n"
        ."Livraison : Kinshasa, frais indiqués sur le devis ; hors Kinshasa sur devis.\n"
        ."Garanties : matériel selon les conditions du fabricant ; main-d'œuvre 12 mois après la mise en service. Exclusions : surtensions du réseau non protégées, mauvaise utilisation, intervention d'un tiers.\n"
        ."Inclus : visite technique, installation selon les normes, mise en service, formation à l'utilisation et rapport remis au client.\n"
        ."Le matériel reste la propriété d'ELECINFO jusqu'au paiement complet. Tout travail supplémentaire fait l'objet d'un avenant signé.",
];
