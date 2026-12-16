<?php

/*
 * Contenu initial des fiches services. Les prestations listées sont celles fournies par la direction
 * d'ELECINFO ; les textes de présentation sont des propositions à valider avant mise en production.
 */
return [
    [
        'domain' => 'electricite', 'icon' => 'zap', 'position' => 1,
        'slug' => ['fr' => 'electricite', 'en' => 'electrical-engineering'],
        'title' => ['fr' => 'Électricité', 'en' => 'Electrical engineering'],
        'summary' => [
            'fr' => 'Installations résidentielles, commerciales et industrielles, basse et haute tension, études, diagnostic et dépannage.',
            'en' => 'Residential, commercial and industrial installations, low and high voltage, design, diagnostics and repair.',
        ],
        'body' => [
            'fr' => "<p>Une installation électrique sûre commence par une étude : puissance nécessaire, sections de câbles, protections, mise à la terre. Nous concevons et réalisons vos installations selon les règles de l'art, puis nous les documentons pour que leur maintenance reste simple.</p><p>Pour les sites industriels, nous intervenons sur les réseaux basse et haute tension (BT/HT) et sur l'instrumentation des équipements de production.</p>",
            'en' => '<p>A safe electrical installation starts with a design study: required power, cable sizing, protection devices, earthing. We design and build your installations to professional standards, then document them so that maintenance stays simple.</p><p>On industrial sites, we work on low and high voltage (LV/HV) networks and on the instrumentation of production equipment.</p>',
        ],
        'offers' => [
            'fr' => ['Installations électriques résidentielles', 'Installations commerciales et industrielles', 'Installations basse et haute tension (BT/HT)', 'Instrumentation industrielle', 'Maintenance préventive et corrective', 'Diagnostic et dépannage', 'Études et conception de systèmes électriques'],
            'en' => ['Residential electrical installations', 'Commercial and industrial installations', 'Low and high voltage installations (LV/HV)', 'Industrial instrumentation', 'Preventive and corrective maintenance', 'Diagnostics and repair', 'Electrical system design and engineering'],
        ],
        'benefits' => [
            'fr' => ['Étude et visite technique avant devis', 'Protections et mise à la terre vérifiées', 'Schémas et rapport remis après travaux'],
            'en' => ['Site visit and study before any quote', 'Protection devices and earthing checked', 'Diagrams and report handed over after the work'],
        ],
        'faq' => [
            'fr' => [['q' => 'Intervenez-vous sur une installation existante ?', 'a' => 'Oui. Nous commençons par un diagnostic pour identifier les risques et les priorités, puis nous proposons une remise en conformité par étapes si nécessaire.']],
            'en' => [['q' => 'Do you work on existing installations?', 'a' => 'Yes. We start with a diagnostic to identify risks and priorities, then propose a step-by-step upgrade if needed.']],
        ],
    ],
    [
        'domain' => 'solaire', 'icon' => 'sun', 'position' => 2,
        'slug' => ['fr' => 'energie-solaire', 'en' => 'solar-energy'],
        'title' => ['fr' => 'Énergie solaire et renouvelable', 'en' => 'Solar and renewable energy'],
        'summary' => [
            'fr' => 'Étude, dimensionnement, installation et maintenance de systèmes photovoltaïques avec batteries et onduleurs.',
            'en' => 'Design, sizing, installation and maintenance of photovoltaic systems with batteries and inverters.',
        ],
        'body' => [
            'fr' => "<p>Un système solaire qui tient dans la durée est un système bien dimensionné : assez de panneaux pour recharger les batteries, assez de batteries pour passer la nuit, un onduleur adapté aux démarrages de vos appareils. Nous partons de votre consommation réelle, pas d'un kit standard.</p><p>Solutions autonomes, hybrides avec le réseau ou avec groupe électrogène : nous vous expliquons les compromis et nous assurons le suivi après la pose.</p>",
            'en' => '<p>A solar system that lasts is a properly sized one: enough panels to recharge the batteries, enough batteries to get through the night, an inverter that handles your appliances\' start-up loads. We start from your actual consumption, not from a standard kit.</p><p>Off-grid, grid-hybrid or generator-hybrid solutions: we explain the trade-offs and follow up after installation.</p>',
        ],
        'offers' => [
            'fr' => ['Études et dimensionnement photovoltaïque', 'Installation de panneaux solaires', 'Solutions de stockage d\'énergie', 'Onduleurs et batteries', 'Solutions d\'autonomie énergétique', 'Solutions hybrides', 'Maintenance des installations solaires', 'Conseil en efficacité énergétique'],
            'en' => ['Photovoltaic studies and sizing', 'Solar panel installation', 'Energy storage solutions', 'Inverters and batteries', 'Energy autonomy solutions', 'Hybrid solutions', 'Solar installation maintenance', 'Energy efficiency consulting'],
        ],
        'benefits' => [
            'fr' => ['Dimensionnement à partir de vos appareils', 'Matériel garanti et traçable', 'Maintenance préventive proposée'],
            'en' => ['Sizing based on your appliances', 'Warranted, traceable equipment', 'Preventive maintenance available'],
        ],
        'faq' => [
            'fr' => [
                ['q' => 'Le simulateur en ligne remplace-t-il l\'étude ?', 'a' => 'Non. Il donne un ordre de grandeur. Un ingénieur ELECINFO valide toujours le dimensionnement après une visite technique.'],
                ['q' => 'Lithium ou plomb ?', 'a' => 'Le lithium coûte plus cher à l\'achat mais supporte des décharges plus profondes et dure plus longtemps. Nous comparons les deux options dans votre devis.'],
            ],
            'en' => [
                ['q' => 'Does the online calculator replace a site study?', 'a' => 'No. It gives an order of magnitude. An ELECINFO engineer always validates the sizing after a site visit.'],
                ['q' => 'Lithium or lead-acid?', 'a' => 'Lithium costs more upfront but supports deeper discharge and lasts longer. We compare both options in your quote.'],
            ],
        ],
    ],
    [
        'domain' => 'informatique', 'icon' => 'monitor-smartphone', 'position' => 3,
        'slug' => ['fr' => 'informatique', 'en' => 'it-services'],
        'title' => ['fr' => 'Informatique et transformation digitale', 'en' => 'IT and digital transformation'],
        'summary' => [
            'fr' => 'Réseaux, connectivité, maintenance du parc, logiciels sur mesure, applications web et mobiles.',
            'en' => 'Networks, connectivity, IT maintenance, custom software, web and mobile applications.',
        ],
        'body' => [
            'fr' => "<p>Vos outils informatiques doivent servir votre activité, pas la ralentir. Nous installons et configurons vos réseaux et vos équipements, assurons leur maintenance, et développons les logiciels et applications dont votre entreprise a besoin.</p>",
            'en' => '<p>Your IT tools should serve your business, not slow it down. We install and configure your networks and equipment, maintain them, and build the software and applications your company needs.</p>',
        ],
        'offers' => [
            'fr' => ['Développement de logiciels personnalisés', 'Applications web et mobiles', 'Installation et configuration de réseaux informatiques', 'Solutions de connectivité Internet', 'Maintenance informatique', 'Installation et configuration des équipements', 'Solutions de gestion informatique des entreprises', 'Conseil en transformation digitale'],
            'en' => ['Custom software development', 'Web and mobile applications', 'Network installation and configuration', 'Internet connectivity solutions', 'IT maintenance', 'Equipment installation and configuration', 'Business management software', 'Digital transformation consulting'],
        ],
        'benefits' => [
            'fr' => ['Câblage et baies documentés', 'Énergie et informatique pensées ensemble', 'Support et maintenance sur contrat'],
            'en' => ['Documented cabling and racks', 'Power and IT designed together', 'Support and maintenance contracts'],
        ],
        'faq' => ['fr' => [], 'en' => []],
    ],
    [
        'domain' => 'electronique', 'icon' => 'cpu', 'position' => 4,
        'slug' => ['fr' => 'electronique', 'en' => 'electronics'],
        'title' => ['fr' => 'Électronique', 'en' => 'Electronics'],
        'summary' => [
            'fr' => 'Électronique industrielle et automobile, diagnostic de cartes, systèmes de sécurité et dispositifs à carte à puce.',
            'en' => 'Industrial and automotive electronics, board diagnostics, security systems and smart-card devices.',
        ],
        'body' => [
            'fr' => "<p>Un équipement à l'arrêt coûte cher. Nos techniciens diagnostiquent les pannes électroniques, réparent lorsque c'est possible et vous conseillent honnêtement lorsque le remplacement est plus raisonnable.</p>",
            'en' => '<p>Idle equipment is expensive. Our technicians diagnose electronic faults, repair when possible and give honest advice when replacement makes more sense.</p>',
        ],
        'offers' => [
            'fr' => ['Électronique industrielle', 'Électronique automobile', 'Diagnostic des pannes électroniques', 'Systèmes électroniques de sécurité', 'Détecteurs de mouvement et de son', 'Dispositifs à carte à puce'],
            'en' => ['Industrial electronics', 'Automotive electronics', 'Electronic fault diagnostics', 'Electronic security systems', 'Motion and sound detectors', 'Smart-card devices'],
        ],
        'benefits' => [
            'fr' => ['Diagnostic avant toute réparation', 'Pièces tracées', 'Conseil réparation ou remplacement'],
            'en' => ['Diagnosis before any repair', 'Traceable parts', 'Repair-or-replace advice'],
        ],
        'faq' => ['fr' => [], 'en' => []],
    ],
    [
        'domain' => 'automatisation', 'icon' => 'house-wifi', 'position' => 5,
        'slug' => ['fr' => 'automatisation-domotique', 'en' => 'automation-smart-buildings'],
        'title' => ['fr' => 'Automatisation et domotique', 'en' => 'Automation and smart buildings'],
        'summary' => [
            'fr' => 'Bâtiments intelligents, automatisation des équipements, contrôle d\'accès et pilotage à distance.',
            'en' => 'Smart buildings, equipment automation, access control and remote management.',
        ],
        'body' => [
            'fr' => "<p>Éclairage, pompes, portails, climatisation, alarmes : l'automatisation fait gagner du temps et de l'énergie. Nous concevons des systèmes simples à utiliser, sécurisés et maintenables.</p>",
            'en' => '<p>Lighting, pumps, gates, air conditioning, alarms: automation saves time and energy. We design systems that are easy to use, secure and maintainable.</p>',
        ],
        'offers' => [
            'fr' => ['Domotique et bâtiments intelligents', 'Automatisation des équipements', 'Systèmes électroniques de sécurité', 'Contrôle d\'accès et carte à puce'],
            'en' => ['Home automation and smart buildings', 'Equipment automation', 'Electronic security systems', 'Access control and smart cards'],
        ],
        'benefits' => [
            'fr' => ['Économies d\'énergie mesurables', 'Interfaces simples', 'Sécurité des accès'],
            'en' => ['Measurable energy savings', 'Simple interfaces', 'Secure access'],
        ],
        'faq' => ['fr' => [], 'en' => []],
    ],
    [
        'domain' => 'maintenance', 'icon' => 'wrench', 'position' => 6,
        'slug' => ['fr' => 'maintenance-depannage', 'en' => 'maintenance-repair'],
        'title' => ['fr' => 'Maintenance et dépannage', 'en' => 'Maintenance and repair'],
        'summary' => [
            'fr' => 'Dépannage, maintenance préventive et corrective, avec rapport écrit après chaque intervention.',
            'en' => 'Repairs, preventive and corrective maintenance, with a written report after every visit.',
        ],
        'body' => [
            'fr' => "<p>Électricité, solaire, informatique ou électronique : signalez une panne en ligne ou par téléphone, nous qualifions l'urgence et planifions l'intervention. Chaque passage donne lieu à un rapport, consultable dans votre espace client.</p>",
            'en' => '<p>Electrical, solar, IT or electronics: report a fault online or by phone, we assess the urgency and schedule the visit. Every visit produces a report, available in your client area.</p>',
        ],
        'offers' => [
            'fr' => ['Diagnostic et dépannage', 'Maintenance préventive planifiée', 'Maintenance corrective', 'Contrats de maintenance avec délais d\'intervention', 'Service après-vente du matériel vendu'],
            'en' => ['Diagnostics and repair', 'Scheduled preventive maintenance', 'Corrective maintenance', 'Maintenance contracts with response times', 'After-sales service for equipment sold'],
        ],
        'benefits' => [
            'fr' => ['Priorité selon l\'urgence', 'Suivi de la demande en ligne', 'Historique de vos équipements'],
            'en' => ['Priority based on urgency', 'Online request tracking', 'Equipment history'],
        ],
        'faq' => ['fr' => [], 'en' => []],
    ],
    [
        'domain' => 'conseil', 'icon' => 'clipboard-check', 'position' => 7,
        'slug' => ['fr' => 'conseil-technique', 'en' => 'technical-consulting'],
        'title' => ['fr' => 'Conseil et accompagnement technique', 'en' => 'Technical consulting'],
        'summary' => [
            'fr' => 'Études techniques, audits, assistance à maîtrise d\'ouvrage et supervision de projets.',
            'en' => 'Technical studies, audits, owner\'s engineering support and project supervision.',
        ],
        'body' => [
            'fr' => "<p>Avant d'investir, il faut savoir quoi acheter et dans quel ordre. Nous réalisons des études et des audits indépendants, nous vous assistons dans le choix des fournisseurs et nous supervisons les travaux jusqu'à la réception.</p>",
            'en' => '<p>Before investing, you need to know what to buy and in which order. We carry out independent studies and audits, help you select suppliers and supervise the work through to acceptance.</p>',
        ],
        'offers' => [
            'fr' => ['Études techniques', 'Audits et diagnostics', 'Assistance à la maîtrise d\'ouvrage', 'Accompagnement des entreprises', 'Orientation et conseil technique', 'Gestion et supervision des projets'],
            'en' => ['Technical studies', 'Audits and diagnostics', 'Owner\'s engineering support', 'Business support', 'Technical guidance and advice', 'Project management and supervision'],
        ],
        'benefits' => [
            'fr' => ['Recommandations écrites et chiffrées', 'Conseil honnête, même pour acheter moins', 'Suivi jusqu\'à la réception'],
            'en' => ['Written, costed recommendations', 'Honest advice, even if it means buying less', 'Follow-up through to acceptance'],
        ],
        'faq' => ['fr' => [], 'en' => []],
    ],
];
