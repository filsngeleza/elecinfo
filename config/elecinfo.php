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
        'email' => 'contact@elecinfo.cd',
        'website' => 'https://www.elecinfo.cd',
        'rccm' => null,
        'id_nat' => null,
        'nif' => null,
        'opening_hours' => ['fr' => 'Lundi au vendredi, 8 h à 17 h ; samedi, 8 h à 13 h (à confirmer)', 'en' => 'Monday to Friday, 8 am to 5 pm; Saturday, 8 am to 1 pm (to be confirmed)'],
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
    'vat_rate' => 16, // TVA RDC, taux standard ; à confirmer par le comptable.
];
