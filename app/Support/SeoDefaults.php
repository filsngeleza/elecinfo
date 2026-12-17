<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Titres et descriptions SEO par défaut (FR/EN) des pages institutionnelles et des services.
 * Seuls les champs encore vides sont remplis : un texte saisi dans l'administration n'est jamais écrasé.
 * Le suffixe « · ELECINFO » est ajouté automatiquement au titre par partials/seo.
 */
final class SeoDefaults
{
    public const PAGES = [
        'about' => [
            'title' => ['fr' => 'À propos : ingénierie électrique à Kinshasa', 'en' => 'About us: electrical engineering in Kinshasa'],
            'description' => ['fr' => 'ELECINFO, entreprise d\'ingénierie de Kinshasa (Kalamu), réunit électricité, énergie solaire, informatique et électronique, de l\'étude à la maintenance.', 'en' => 'ELECINFO, an engineering company in Kinshasa (Kalamu), brings together electrical, solar, IT and electronics work, from design to maintenance.'],
        ],
        'vision' => [
            'title' => ['fr' => 'Mission, vision et valeurs d\'ELECINFO', 'en' => 'ELECINFO mission, vision and values'],
            'description' => ['fr' => 'Une énergie fiable et des technologies utiles pour chaque foyer et chaque entreprise en RDC : la mission, la promesse et les valeurs d\'ELECINFO.', 'en' => 'Reliable energy and useful technology for every home and business in the DRC: ELECINFO\'s mission, promise and values.'],
        ],
        'contracts' => [
            'title' => ['fr' => 'Contrats de maintenance électrique et solaire', 'en' => 'Electrical and solar maintenance contracts'],
            'description' => ['fr' => 'Contrats de maintenance à Kinshasa : visites préventives planifiées et délais d\'intervention écrits pour vos installations électriques, solaires et réseaux.', 'en' => 'Maintenance contracts in Kinshasa: scheduled preventive visits and written response times for your electrical, solar and IT installations.'],
        ],
        'legal' => [
            'title' => ['fr' => 'Mentions légales', 'en' => 'Legal notice'],
            'description' => ['fr' => 'Mentions légales du site elecinfo.pro : éditeur ELECINFO, siège à Kalamu, Kinshasa, coordonnées, hébergement et propriété intellectuelle.', 'en' => 'Legal notice for elecinfo.pro: publisher ELECINFO, head office in Kalamu, Kinshasa, contact details, hosting and intellectual property.'],
        ],
        'privacy' => [
            'title' => ['fr' => 'Politique de confidentialité', 'en' => 'Privacy policy'],
            'description' => ['fr' => 'Données personnelles chez ELECINFO : informations collectées, finalités, durée de conservation, sécurité et vos droits sur vos données.', 'en' => 'Personal data at ELECINFO: what we collect, why, how long we keep it, how we protect it and your rights over your data.'],
        ],
        'terms' => [
            'title' => ['fr' => 'Conditions générales de vente et de services', 'en' => 'Terms and conditions of sale and services'],
            'description' => ['fr' => 'Conditions générales de vente et de services d\'ELECINFO. En attendant leur publication, chaque devis précise validité, paiement, délais et garanties.', 'en' => 'ELECINFO terms and conditions of sale and services. Until they are published, each quote states validity, payment terms, lead times and warranties.'],
        ],
        'cookies' => [
            'title' => ['fr' => 'Cookies et mesure d\'audience', 'en' => 'Cookies and audience measurement'],
            'description' => ['fr' => 'Cookies utilisés sur elecinfo.pro : uniquement des cookies techniques, une mesure d\'audience anonyme sans cookie, et vos choix de consentement.', 'en' => 'Cookies on elecinfo.pro: technical cookies only, anonymous audience measurement without cookies, and your consent choices.'],
        ],
    ];

    public const SERVICES = [
        'electricite' => [
            'title' => ['fr' => 'Électricité BT/HT et dépannage à Kinshasa', 'en' => 'LV/HV electrical work and repairs in Kinshasa'],
            'description' => ['fr' => 'Installations électriques résidentielles, commerciales et industrielles à Kinshasa : basse et haute tension, tableaux, études, diagnostic et dépannage.', 'en' => 'Residential, commercial and industrial electrical installations in Kinshasa: low and high voltage, switchboards, design, diagnosis and repairs.'],
        ],
        'solaire' => [
            'title' => ['fr' => 'Installation de panneaux solaires à Kinshasa', 'en' => 'Solar panel installation in Kinshasa'],
            'description' => ['fr' => 'Panneaux solaires, batteries et onduleurs à Kinshasa : étude, dimensionnement, installation et maintenance de votre système photovoltaïque par ELECINFO.', 'en' => 'Solar panels, batteries and inverters in Kinshasa: design, sizing, installation and maintenance of your photovoltaic system by ELECINFO.'],
        ],
        'informatique' => [
            'title' => ['fr' => 'Réseaux, maintenance et logiciels à Kinshasa', 'en' => 'Networks, IT support and software in Kinshasa'],
            'description' => ['fr' => 'Informatique pour entreprises à Kinshasa : réseaux et Wi-Fi, connexion Internet, maintenance du parc, logiciels sur mesure, applications web et mobiles.', 'en' => 'Business IT in Kinshasa: networks and Wi-Fi, Internet connectivity, computer maintenance, custom software, web and mobile applications.'],
        ],
        'electronique' => [
            'title' => ['fr' => 'Électronique, sécurité et diagnostic à Kinshasa', 'en' => 'Electronics, security and diagnostics in Kinshasa'],
            'description' => ['fr' => 'Électronique industrielle et automobile à Kinshasa : diagnostic et réparation de cartes, systèmes de sécurité, détecteurs et dispositifs à carte à puce.', 'en' => 'Industrial and automotive electronics in Kinshasa: board diagnosis and repair, security systems, detectors and smart-card devices.'],
        ],
        'automatisation' => [
            'title' => ['fr' => 'Domotique et automatisation à Kinshasa', 'en' => 'Home automation and control in Kinshasa'],
            'description' => ['fr' => 'Domotique et bâtiments intelligents à Kinshasa : automatisation des équipements, contrôle d\'accès et pilotage à distance de l\'éclairage et de l\'énergie.', 'en' => 'Home automation and smart buildings in Kinshasa: automated equipment, access control and remote control of lighting and energy.'],
        ],
        'maintenance' => [
            'title' => ['fr' => 'Maintenance et dépannage à Kinshasa', 'en' => 'Maintenance and repair in Kinshasa'],
            'description' => ['fr' => 'Dépannage électrique, solaire et informatique à Kinshasa : maintenance préventive et corrective, avec un rapport écrit après chaque intervention.', 'en' => 'Electrical, solar and IT repairs in Kinshasa: preventive and corrective maintenance, with a written report after every visit.'],
        ],
        'conseil' => [
            'title' => ['fr' => 'Conseil technique et audits à Kinshasa', 'en' => 'Technical consulting and audits in Kinshasa'],
            'description' => ['fr' => 'Études techniques, audits énergétiques et électriques, assistance à maîtrise d\'ouvrage et supervision de projets à Kinshasa et en RDC.', 'en' => 'Technical studies, energy and electrical audits, owner\'s engineering and project supervision in Kinshasa and across the DRC.'],
        ],
    ];

    /** Remplit les champs SEO vides des pages et des services existants. */
    public static function fillEmpty(): void
    {
        self::fill('pages', 'key', self::PAGES);
        self::fill('services', 'domain', self::SERVICES);
    }

    /** Complète, langue par langue, les champs seo_title / seo_description vides. */
    private static function fill(string $table, string $keyColumn, array $texts): void
    {
        foreach ($texts as $key => $t) {
            foreach (DB::table($table)->where($keyColumn, $key)->get(['id', 'seo_title', 'seo_description']) as $row) {
                $update = [];
                foreach (['seo_title' => 'title', 'seo_description' => 'description'] as $column => $field) {
                    $current = json_decode((string) $row->{$column}, true) ?: [];
                    $merged = $current;
                    foreach ($t[$field] as $locale => $value) {
                        if (trim((string) ($current[$locale] ?? '')) === '') {
                            $merged[$locale] = $value;
                        }
                    }
                    if ($merged !== $current) {
                        $update[$column] = json_encode($merged, JSON_UNESCAPED_UNICODE);
                    }
                }
                if ($update) {
                    DB::table($table)->where('id', $row->id)->update($update);
                }
            }
        }
    }
}
