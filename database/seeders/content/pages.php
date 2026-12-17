<?php

/*
 * Pages institutionnelles et légales. Textes proposés à partir de la plateforme de marque (charte v1.0)
 * et des informations fournies par la direction. Les pages légales sont marquées « à valider par un juriste ».
 */
$rt = fn (string $html) => ['type' => 'rich_text', 'data' => ['content' => $html]];
$cards = fn (array $items, ?string $title = null) => ['type' => 'cards', 'data' => ['title' => $title, 'items' => $items]];

return [
    [
        'key' => 'about',
        'slug' => ['fr' => 'a-propos', 'en' => 'about'],
        'title' => ['fr' => 'À propos d\'ELECINFO', 'en' => 'About ELECINFO'],
        'intro' => [
            'fr' => 'Une entreprise d\'ingénierie basée à Kinshasa qui réunit l\'électricité, l\'énergie solaire, l\'informatique et l\'électronique.',
            'en' => 'An engineering company based in Kinshasa bringing together electrical engineering, solar energy, IT and electronics.',
        ],
        'blocks' => [
            'fr' => [
                $rt('<p>À Kinshasa, une coupure arrête un commerce, un serveur, une salle de classe. Beaucoup ont déjà acheté un kit qui n\'a pas tenu, ou attendu un dépanneur qui n\'est jamais revenu. ELECINFO travaille autrement : étudier avant de vendre, installer selon les règles de l\'art, et rester là après.</p><p>Nous concevons, réalisons, installons, dépannons et entretenons des systèmes électriques, solaires, électroniques et informatiques. Nous fournissons aussi le matériel et le conseil technique qui vont avec, pour que nos clients n\'aient qu\'un seul interlocuteur responsable.</p>'),
                $cards([
                    ['icon' => 'zap', 'title' => 'Électricité', 'text' => 'Résidentiel, tertiaire et industriel, basse et haute tension, instrumentation.'],
                    ['icon' => 'sun', 'title' => 'Énergie solaire', 'text' => 'Dimensionnement, stockage, onduleurs, solutions hybrides et maintenance.'],
                    ['icon' => 'monitor-smartphone', 'title' => 'Informatique', 'text' => 'Réseaux, connectivité, maintenance, logiciels et applications.'],
                    ['icon' => 'cpu', 'title' => 'Électronique et automatisation', 'text' => 'Diagnostic, sécurité électronique, domotique et automatismes.'],
                ], 'Nos métiers'),
            ],
            'en' => [
                $rt('<p>In Kinshasa, a power cut stops a shop, a server, a classroom. Many people have already bought a kit that did not last, or waited for a repairman who never came back. ELECINFO works differently: study before selling, install to professional standards, and stay around afterwards.</p><p>We design, build, install, repair and maintain electrical, solar, electronic and IT systems. We also supply the equipment and technical advice that go with them, so our clients deal with a single accountable partner.</p>'),
                $cards([
                    ['icon' => 'zap', 'title' => 'Electrical', 'text' => 'Residential, commercial and industrial, low and high voltage, instrumentation.'],
                    ['icon' => 'sun', 'title' => 'Solar energy', 'text' => 'Sizing, storage, inverters, hybrid solutions and maintenance.'],
                    ['icon' => 'monitor-smartphone', 'title' => 'IT', 'text' => 'Networks, connectivity, maintenance, software and applications.'],
                    ['icon' => 'cpu', 'title' => 'Electronics and automation', 'text' => 'Diagnostics, electronic security, smart buildings and automation.'],
                ], 'What we do'),
            ],
        ],
    ],
    [
        'key' => 'vision',
        'slug' => ['fr' => 'vision-et-valeurs', 'en' => 'vision-and-values'],
        'title' => ['fr' => 'Notre vision et nos valeurs', 'en' => 'Our vision and values'],
        'intro' => [
            'fr' => 'Une RDC où chaque foyer et chaque entreprise dispose d\'une énergie fiable et de technologies qui servent vraiment son activité.',
            'en' => 'A DRC where every household and business has reliable energy and technology that genuinely serves its activity.',
        ],
        'blocks' => [
            'fr' => [
                $rt('<h2>Notre mission</h2><p>Concevoir, installer et entretenir des solutions électriques, solaires, électroniques et informatiques sûres et durables, avec un seul interlocuteur responsable, de l\'étude à la maintenance.</p><h2>Notre promesse</h2><p>ELECINFO conçoit, installe et entretient des systèmes d\'énergie et de technologie qui marchent, et reste responsable du résultat après la pose.</p>'),
                $cards([
                    ['icon' => 'shield-check', 'title' => 'Fiabilité', 'text' => 'Ce qui est installé doit fonctionner, et ce qui est promis est tenu.'],
                    ['icon' => 'hard-hat', 'title' => 'Sécurité', 'text' => 'Normes, protections et équipements de protection ne sont jamais négociables.'],
                    ['icon' => 'eye', 'title' => 'Transparence', 'text' => 'Devis clairs, conseils honnêtes, même quand le client doit acheter moins.'],
                    ['icon' => 'leaf', 'title' => 'Durabilité', 'text' => 'Des solutions qui durent et une énergie plus propre.'],
                    ['icon' => 'handshake', 'title' => 'Proximité', 'text' => 'Une équipe joignable, qui explique et revient quand il le faut.'],
                ], 'Nos valeurs'),
            ],
            'en' => [
                $rt('<h2>Our mission</h2><p>Design, install and maintain safe and durable electrical, solar, electronic and IT solutions, with a single accountable partner from study to maintenance.</p><h2>Our promise</h2><p>ELECINFO designs, installs and maintains energy and technology systems that work, and remains accountable for the result after installation.</p>'),
                $cards([
                    ['icon' => 'shield-check', 'title' => 'Reliability', 'text' => 'What we install must work, and what we promise is delivered.'],
                    ['icon' => 'hard-hat', 'title' => 'Safety', 'text' => 'Standards, protection devices and protective equipment are never negotiable.'],
                    ['icon' => 'eye', 'title' => 'Transparency', 'text' => 'Clear quotes and honest advice, even when the client should buy less.'],
                    ['icon' => 'leaf', 'title' => 'Sustainability', 'text' => 'Solutions that last and cleaner energy.'],
                    ['icon' => 'handshake', 'title' => 'Proximity', 'text' => 'A reachable team that explains and comes back when needed.'],
                ], 'Our values'),
            ],
        ],
    ],
    [
        'key' => 'contracts',
        'slug' => ['fr' => 'contrats-de-maintenance', 'en' => 'maintenance-contracts'],
        'title' => ['fr' => 'Contrats de maintenance', 'en' => 'Maintenance contracts'],
        'intro' => [
            'fr' => 'Des visites préventives planifiées et des délais d\'intervention écrits pour vos installations électriques, solaires et informatiques.',
            'en' => 'Scheduled preventive visits and written response times for your electrical, solar and IT installations.',
        ],
        'blocks' => [
            'fr' => [
                $rt('<p>Une installation entretenue tombe moins en panne et dure plus longtemps. Un contrat de maintenance ELECINFO fixe à l\'avance le calendrier des visites préventives, les délais d\'intervention en cas de panne et le suivi de vos équipements.</p><p>Le contenu exact (fréquence, délais, pièces incluses) est défini avec vous après un état des lieux de vos installations.</p>'),
                $cards([
                    ['icon' => 'calendar-clock', 'title' => 'Maintenance préventive', 'text' => 'Contrôles, nettoyage des panneaux, tests des batteries et des protections selon un calendrier.'],
                    ['icon' => 'wrench', 'title' => 'Dépannage prioritaire', 'text' => 'Délais d\'intervention écrits dans le contrat selon la criticité de vos équipements.'],
                    ['icon' => 'file-text', 'title' => 'Rapports et historique', 'text' => 'Chaque visite fait l\'objet d\'un rapport consultable dans votre espace client.'],
                ], 'Ce que comprend un contrat'),
            ],
            'en' => [
                $rt('<p>A maintained installation breaks down less and lasts longer. An ELECINFO maintenance contract sets in advance the schedule of preventive visits, response times in case of failure and the follow-up of your equipment.</p><p>The exact content (frequency, response times, included parts) is defined with you after an inspection of your installations.</p>'),
                $cards([
                    ['icon' => 'calendar-clock', 'title' => 'Preventive maintenance', 'text' => 'Checks, panel cleaning, battery and protection tests on a set schedule.'],
                    ['icon' => 'wrench', 'title' => 'Priority repairs', 'text' => 'Response times written into the contract according to how critical your equipment is.'],
                    ['icon' => 'file-text', 'title' => 'Reports and history', 'text' => 'Every visit produces a report available in your client area.'],
                ], 'What a contract includes'),
            ],
        ],
    ],
    [
        'key' => 'legal', 'legal' => true,
        'slug' => ['fr' => 'mentions-legales', 'en' => 'legal-notice'],
        'title' => ['fr' => 'Mentions légales', 'en' => 'Legal notice'],
        'intro' => ['fr' => null, 'en' => null],
        'blocks' => [
            'fr' => [$rt('<h2>Éditeur du site</h2><p>ELECINFO<br>41, avenue Baobab, quartier Kauka, commune de Kalamu, Kinshasa, République démocratique du Congo<br>Téléphone : +243 816 861 600 · +243 976 535 538<br>E-mail : contact@elecinfo.pro</p><p>Forme juridique, RCCM, identification nationale et numéro d\'impôt : informations en cours de transmission par la direction.</p><h2>Directeur de la publication</h2><p>À compléter.</p><h2>Hébergement</h2><p>OVH SAS, 2 rue Kellermann, 59100 Roubaix, France.</p><h2>Propriété intellectuelle</h2><p>Le logo, la charte graphique et les contenus de ce site sont la propriété d\'ELECINFO. Toute reproduction sans autorisation écrite est interdite.</p>')],
            'en' => [$rt('<h2>Publisher</h2><p>ELECINFO<br>41, avenue Baobab, Kauka district, Kalamu, Kinshasa, Democratic Republic of the Congo<br>Phone: +243 816 861 600 · +243 976 535 538<br>Email: contact@elecinfo.pro</p><p>Legal form, trade register (RCCM), national identification and tax numbers: to be provided by management.</p><h2>Publication director</h2><p>To be completed.</p><h2>Hosting</h2><p>OVH SAS, 2 rue Kellermann, 59100 Roubaix, France.</p><h2>Intellectual property</h2><p>The logo, brand guidelines and content of this website are the property of ELECINFO. Any reproduction without written permission is prohibited.</p>')],
        ],
    ],
    [
        'key' => 'privacy', 'legal' => true,
        'slug' => ['fr' => 'politique-de-confidentialite', 'en' => 'privacy-policy'],
        'title' => ['fr' => 'Politique de confidentialité', 'en' => 'Privacy policy'],
        'intro' => ['fr' => 'Comment ELECINFO collecte, utilise et protège vos données personnelles.', 'en' => 'How ELECINFO collects, uses and protects your personal data.'],
        'blocks' => [
            'fr' => [$rt('<h2>Données collectées</h2><p>Nous collectons uniquement les données nécessaires au traitement de vos demandes : nom, coordonnées, adresse du site d\'intervention, description du besoin, fichiers que vous joignez, et, si vous créez un compte, vos identifiants de connexion.</p><h2>Finalités</h2><ul><li>Répondre à vos demandes de devis, d\'intervention ou de contact ;</li><li>Exécuter les prestations et assurer le service après-vente ;</li><li>Vous envoyer la lettre d\'information, uniquement si vous y avez consenti.</li></ul><h2>Conservation</h2><p>Les données des prospects sont conservées trois ans après le dernier contact ; celles des clients pendant la durée de la relation commerciale puis selon les obligations légales applicables.</p><h2>Sécurité</h2><p>Les échanges sont chiffrés (HTTPS). Les fichiers transmis sont stockés hors de l\'espace public du site et ne sont accessibles qu\'au personnel habilité.</p><h2>Vos droits</h2><p>Vous pouvez demander l\'accès, la rectification ou la suppression de vos données en écrivant à contact@elecinfo.pro.</p><h2>Mesure d\'audience</h2><p>Aucun outil de mesure d\'audience n\'est chargé sans votre accord.</p>')],
            'en' => [$rt('<h2>Data collected</h2><p>We only collect the data needed to handle your requests: name, contact details, site address, description of your needs, files you attach and, if you create an account, your login credentials.</p><h2>Purposes</h2><ul><li>Answering your quote, service or contact requests;</li><li>Delivering services and after-sales support;</li><li>Sending the newsletter, only if you have consented.</li></ul><h2>Retention</h2><p>Prospect data is kept for three years after the last contact; client data for the duration of the business relationship and then as required by applicable law.</p><h2>Security</h2><p>All exchanges are encrypted (HTTPS). Uploaded files are stored outside the public area of the website and are only accessible to authorised staff.</p><h2>Your rights</h2><p>You may request access to, correction or deletion of your data by writing to contact@elecinfo.pro.</p><h2>Audience measurement</h2><p>No audience measurement tool is loaded without your consent.</p>')],
        ],
    ],
    [
        'key' => 'terms', 'legal' => true,
        'slug' => ['fr' => 'conditions-generales', 'en' => 'terms-and-conditions'],
        'title' => ['fr' => 'Conditions générales de vente et de services', 'en' => 'Terms and conditions of sale and services'],
        'intro' => ['fr' => null, 'en' => null],
        'blocks' => [
            'fr' => [$rt('<p>Les conditions générales de vente et de prestation de services d\'ELECINFO sont en cours de rédaction et de validation juridique. Elles seront publiées ici avant l\'ouverture de la vente en ligne. Dans l\'intervalle, chaque devis précise les conditions applicables (validité, modalités de paiement, délais, garanties).</p>')],
            'en' => [$rt('<p>ELECINFO\'s terms and conditions of sale and services are being drafted and legally reviewed. They will be published here before online sales open. In the meantime, each quote states the applicable conditions (validity, payment terms, lead times, warranties).</p>')],
        ],
    ],
    [
        'key' => 'cookies', 'legal' => true,
        'slug' => ['fr' => 'cookies', 'en' => 'cookies'],
        'title' => ['fr' => 'Cookies et mesure d\'audience', 'en' => 'Cookies and audience measurement'],
        'intro' => ['fr' => null, 'en' => null],
        'blocks' => [
            'fr' => [$rt('<p>Le site utilise uniquement des cookies techniques indispensables : session, sécurité des formulaires et préférence de langue. Ils ne servent pas à vous suivre.</p><p>Pour améliorer le site, nous comptons les pages consultées de façon anonyme et sans cookie : seuls des totaux par jour sont conservés (page, site d\'origine, type d\'appareil, langue), sans adresse IP ni identifiant. Les navigateurs qui envoient le signal « Do Not Track » ou « Global Privacy Control » ne sont pas comptés.</p><p>Si un outil de mesure d\'audience est activé, il n\'est chargé qu\'après votre accord explicite, que vous pouvez retirer en effaçant les données du site dans votre navigateur.</p>')],
            'en' => [$rt('<p>This website only uses strictly necessary technical cookies: session, form security and language preference. They are not used to track you.</p><p>To improve the site, we count page views anonymously and without cookies: only daily totals are kept (page, referring site, device type, language), with no IP address or identifier. Browsers sending a Do Not Track or Global Privacy Control signal are not counted.</p><p>If an audience measurement tool is enabled, it is only loaded after your explicit consent, which you can withdraw by clearing the site data in your browser.</p>')],
        ],
    ],
];
