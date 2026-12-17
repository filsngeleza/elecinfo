<?php

/*
 * M19 « Aide automatique » : méthodes locales (recherche par mots-clés, statistiques sur l'historique),
 * sans service d'IA externe ni clé. Brancher un modèle de langage payant demande l'accord de la direction.
 */
return [
    // Assistant du site public : désactivé tant que la direction ne l'a pas activé dans Paramètres.
    'assistant' => [
        'min_score' => 2.0,
        'max_results' => 3,
        'log_days' => 90,
    ],

    // Recommandations boutique : affichées seulement avec un catalogue suffisant.
    'recommendations' => [
        'min_catalog' => (int) env('AI_RECO_MIN_CATALOG', 20),
        'min_pair_orders' => 2,
    ],

    // Suggestions de lignes de devis : nombre minimal de devis acceptés dans le domaine.
    'quote_suggestions' => ['min_quotes' => 3, 'max' => 8],

    // Prévision des besoins de stock : historique minimal (mois).
    'forecast' => ['min_months' => 12],

    // Mots-clés de qualification (texte normalisé : minuscules, sans accents).
    'domains' => [
        'solaire' => ['solaire', 'panneau', 'photovoltaique', 'onduleur', 'batterie', 'regulateur', 'kit', 'pv', 'mppt'],
        'electricite' => ['electricite', 'electrique', 'tableau', 'disjoncteur', 'cablage', 'prise', 'courant', 'snel', 'compteur', 'eclairage', 'groupe', 'electrogene', 'court', 'circuit'],
        'informatique' => ['informatique', 'ordinateur', 'reseau', 'wifi', 'serveur', 'internet', 'imprimante', 'logiciel', 'pc', 'routeur', 'switch', 'cablage reseau'],
        'electronique' => ['electronique', 'carte', 'circuit imprime', 'composant', 'soudure', 'reparation carte'],
        'automatisation' => ['automatisme', 'automate', 'automatisation', 'domotique', 'portail', 'capteur', 'plc', 'variateur', 'moteur'],
        'maintenance' => ['maintenance', 'entretien', 'preventive', 'contrat', 'visite', 'revision'],
        'conseil' => ['audit', 'conseil', 'etude', 'dimensionnement', 'formation', 'expertise'],
        'commerce' => ['achat', 'acheter', 'prix', 'vente', 'materiel', 'livraison', 'commande', 'stock'],
    ],
    'urgent' => ['urgent', 'urgence', 'fumee', 'feu', 'incendie', 'brule', 'etincelle', 'electrocution', 'choc', 'coupure totale', 'plus de courant', 'danger', 'odeur de brule'],
    'high' => ['panne', 'arret', 'ne fonctionne plus', 'en panne', 'coupure', 'bloque', 'hopital', 'clinique'],
    'types' => [
        'installation' => ['installation', 'installer', 'nouveau', 'pose', 'poser', 'mise en place'],
        'preventive' => ['entretien', 'preventive', 'revision', 'visite periodique', 'nettoyage'],
        'depannage' => ['panne', 'depannage', 'ne fonctionne', 'arret', 'coupure', 'fumee', 'reparation', 'reparer'],
    ],
];
