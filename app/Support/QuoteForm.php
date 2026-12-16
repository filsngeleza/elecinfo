<?php

namespace App\Support;

/**
 * Questions propres à chaque domaine du formulaire de devis (M03 « formulaires par domaine »).
 * Libellés en français (clés de traduction), valeurs stables en base.
 */
class QuoteForm
{
    public const COMMUNES = ['Bandalungwa', 'Barumbu', 'Bumbu', 'Gombe', 'Kalamu', 'Kasa-Vubu', 'Kimbanseke', 'Kinshasa', 'Kintambo', 'Kisenso', 'Lemba', 'Limete', 'Lingwala', 'Makala', 'Maluku', 'Masina', 'Matete', 'Mont-Ngafula', 'Ndjili', 'Ngaba', 'Ngaliema', 'Ngiri-Ngiri', 'Nsele', 'Selembao'];

    public static function timelines(): array
    {
        return ['urgent' => __('Urgent (moins d\'une semaine)'), 'month' => __('Dans le mois'), 'quarter' => __('D\'ici 3 mois'), 'later' => __('Plus tard / à l\'étude')];
    }

    public static function budgets(): array
    {
        return ['lt1k' => __('Moins de 1 000 USD'), '1k-5k' => __('1 000 à 5 000 USD'), '5k-20k' => __('5 000 à 20 000 USD'), 'gt20k' => __('Plus de 20 000 USD'), 'unknown' => __('Je ne sais pas encore')];
    }

    public static function buildingTypes(): array
    {
        return ['house' => __('Maison / appartement'), 'office' => __('Bureau'), 'shop' => __('Commerce'), 'school' => __('École / santé'), 'industry' => __('Site industriel'), 'other' => __('Autre')];
    }

    /** @return array<string, array<int, array{name:string, type:string, label:string, options?:array, required?:bool, hint?:string, min?:int, max?:int}>> */
    public static function fields(): array
    {
        $building = ['name' => 'building_type', 'type' => 'select', 'label' => __('Type de bâtiment'), 'options' => self::buildingTypes(), 'required' => true];

        return [
            'solaire' => [
                $building,
                ['name' => 'solar_need', 'type' => 'radio', 'label' => __('Votre objectif'), 'required' => true, 'options' => ['autonomous' => __('Être autonome (sans réseau)'), 'hybrid' => __('Compléter le réseau SNEL'), 'backup' => __('Secours pendant les coupures')]],
                ['name' => 'current_backup', 'type' => 'select', 'label' => __('Source de secours actuelle'), 'options' => ['none' => __('Aucune'), 'generator' => __('Groupe électrogène'), 'inverter' => __('Onduleur et batteries'), 'solar' => __('Installation solaire existante')]],
                ['name' => 'roof_type', 'type' => 'select', 'label' => __('Type de toiture'), 'options' => ['sheet' => __('Tôle'), 'concrete' => __('Dalle béton'), 'tiles' => __('Tuiles'), 'ground' => __('Pose au sol possible'), 'unknown' => __('Je ne sais pas')]],
                ['name' => 'monthly_spend', 'type' => 'text', 'label' => __('Dépense mensuelle en électricité ou carburant (approx.)'), 'hint' => __('Exemple : 150 USD de carburant par mois')],
            ],
            'electricite' => [
                $building,
                ['name' => 'work_type', 'type' => 'radio', 'label' => __('Nature des travaux'), 'required' => true, 'options' => ['new' => __('Installation neuve'), 'renovation' => __('Rénovation / mise en conformité'), 'extension' => __('Extension'), 'industrial' => __('Industriel BT/HT'), 'study' => __('Étude seulement')]],
                ['name' => 'surface_m2', 'type' => 'number', 'label' => __('Surface approximative (m²)'), 'min' => 1, 'max' => 1000000],
                ['name' => 'power_kva', 'type' => 'number', 'label' => __('Puissance souscrite ou souhaitée (kVA)'), 'min' => 1, 'max' => 100000, 'hint' => __('Laisser vide si inconnue')],
            ],
            'informatique' => [
                ['name' => 'it_need', 'type' => 'checkboxes', 'label' => __('Votre besoin'), 'required' => true, 'options' => ['network' => __('Réseau informatique'), 'internet' => __('Connexion Internet'), 'maintenance' => __('Maintenance du parc'), 'equipment' => __('Équipements (postes, serveurs, imprimantes)'), 'software' => __('Logiciel sur mesure'), 'app' => __('Application web ou mobile'), 'consulting' => __('Conseil en transformation digitale')]],
                ['name' => 'workstations', 'type' => 'number', 'label' => __('Nombre de postes de travail'), 'min' => 1, 'max' => 100000],
                ['name' => 'sites_count', 'type' => 'number', 'label' => __('Nombre de sites à relier'), 'min' => 1, 'max' => 1000],
            ],
            'electronique' => [
                ['name' => 'equipment_kind', 'type' => 'select', 'label' => __('Type d\'équipement'), 'required' => true, 'options' => ['industrial' => __('Électronique industrielle'), 'automotive' => __('Électronique automobile'), 'security' => __('Système de sécurité'), 'detectors' => __('Détecteurs de mouvement ou de son'), 'smartcard' => __('Dispositif à carte à puce'), 'other' => __('Autre')]],
                ['name' => 'brand_model', 'type' => 'text', 'label' => __('Marque et modèle'), 'hint' => __('Si connus')],
                ['name' => 'repair_or_new', 'type' => 'radio', 'label' => __('Il s\'agit de'), 'required' => true, 'options' => ['repair' => __('Diagnostic / réparation'), 'new' => __('Nouvelle installation')]],
            ],
            'automatisation' => [
                $building,
                ['name' => 'automation_scope', 'type' => 'checkboxes', 'label' => __('Ce que vous souhaitez automatiser'), 'required' => true, 'options' => ['lighting' => __('Éclairage'), 'pumps' => __('Pompes à eau'), 'gate' => __('Portail'), 'hvac' => __('Climatisation'), 'alarm' => __('Alarme'), 'access' => __('Contrôle d\'accès'), 'cctv' => __('Vidéosurveillance'), 'machines' => __('Équipements industriels')]],
            ],
            'maintenance' => [
                ['name' => 'maintenance_scope', 'type' => 'checkboxes', 'label' => __('Équipements concernés'), 'required' => true, 'options' => ['electrical' => __('Installation électrique'), 'solar' => __('Installation solaire'), 'it' => __('Parc informatique'), 'electronics' => __('Équipements électroniques'), 'generator' => __('Groupe électrogène')]],
                ['name' => 'maintenance_type', 'type' => 'radio', 'label' => __('Formule souhaitée'), 'required' => true, 'options' => ['contract' => __('Contrat de maintenance préventive'), 'one_off' => __('Intervention ponctuelle')]],
                ['name' => 'sites_count', 'type' => 'number', 'label' => __('Nombre de sites'), 'min' => 1, 'max' => 1000],
            ],
            'conseil' => [
                ['name' => 'consulting_type', 'type' => 'checkboxes', 'label' => __('Prestation recherchée'), 'required' => true, 'options' => ['study' => __('Étude technique'), 'audit' => __('Audit / diagnostic'), 'amo' => __('Assistance à maîtrise d\'ouvrage'), 'supervision' => __('Supervision de projet'), 'advice' => __('Orientation et conseil')]],
                ['name' => 'project_stage', 'type' => 'select', 'label' => __('Avancement du projet'), 'options' => ['idea' => __('Idée'), 'design' => __('Conception'), 'tender' => __('Consultation des fournisseurs'), 'works' => __('Travaux en cours'), 'done' => __('Installation existante')]],
            ],
            'commerce' => [
                ['name' => 'products', 'type' => 'textarea', 'label' => __('Matériel recherché et quantités'), 'required' => true, 'hint' => __('Références, marques ou caractéristiques si vous les connaissez')],
                ['name' => 'with_installation', 'type' => 'radio', 'label' => __('Installation'), 'required' => true, 'options' => ['yes' => __('Fourniture et installation'), 'no' => __('Fourniture seule')]],
            ],
        ];
    }

    /** Règles de validation des réponses propres au domaine. */
    public static function rules(string $domain): array
    {
        $rules = [];
        foreach (self::fields()[$domain] ?? [] as $f) {
            $req = ! empty($f['required']) ? 'required' : 'nullable';
            $key = 'answers.'.$f['name'];
            $rules[$key] = match ($f['type']) {
                'select', 'radio' => [$req, 'string', 'in:'.implode(',', array_keys($f['options']))],
                'checkboxes' => [$req, 'array', 'min:'.(! empty($f['required']) ? 1 : 0)],
                'number' => [$req, 'integer', 'min:'.($f['min'] ?? 0), 'max:'.($f['max'] ?? 1000000)],
                'textarea' => [$req, 'string', 'max:3000'],
                default => [$req, 'string', 'max:255'],
            };
            if ($f['type'] === 'checkboxes') {
                $rules[$key.'.*'] = ['string', 'in:'.implode(',', array_keys($f['options']))];
            }
        }

        return $rules;
    }

    /** Réponses lisibles (libellé → valeur) pour le back-office et les e-mails. */
    public static function describe(string $domain, array $answers): array
    {
        $out = [];
        foreach (self::fields()[$domain] ?? [] as $f) {
            $v = $answers[$f['name']] ?? null;
            if ($v === null || $v === '' || $v === []) {
                continue;
            }
            if (isset($f['options'])) {
                $v = collect((array) $v)->map(fn ($k) => $f['options'][$k] ?? $k)->implode(', ');
            }
            $out[$f['label']] = (string) $v;
        }

        return $out;
    }
}
