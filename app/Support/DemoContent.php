<?php

namespace App\Support;

use App\Models\CaseStudy;
use App\Models\Media;
use App\Models\Post;
use App\Models\PriceItem;
use App\Models\Product;
use App\Models\Setting;
use App\Services\MediaProcessor;
use App\Services\SettingsRepository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Contenus de DÉMONSTRATION du site public (prix, matériel, réalisations, articles).
 *
 * Demandés par la direction pour présenter le site avant de disposer des contenus réels.
 * Règles : tout titre commence par « [DÉMO] », chaque ligne porte is_demo = true et le site affiche
 * le badge « Exemple fictif (démo) ». Aucun nom de client, partenaire, marque ou témoignage n'est inventé :
 * les réalisations sont présentées comme des exemples fictifs, pas comme des chantiers effectués.
 * load() est idempotent ; remove() supprime tout ce que load() a créé, y compris les prix du simulateur.
 */
class DemoContent
{
    public const PREFIX = '[DÉMO] ';

    /** Prix fictifs du simulateur solaire (USD), clé de paramètre => valeur. */
    public const SOLAR_PRICES = ['solar.price_per_wp' => 1.1, 'solar.price_per_kwh_battery' => 380, 'solar.price_per_kva_inverter' => 260];

    /** Dossier des illustrations de démonstration (dessins vectoriels aux couleurs ELECINFO, pas des photos de chantiers). */
    public const IMAGES_DIR = 'resources/demo/images';

    /** Photos libres de droits (Pexels) associées aux démos ; sources dans CREDITS.md. */
    public const PHOTOS_DIR = 'resources/demo/photos';

    /** Dossier du disque public où les illustrations chargées sont copiées ; tout ce qui s'y trouve est retiré avec la démo. */
    public const MEDIA_DIR = 'media/demo';

    /** Paramètre qui mémorise les prix du simulateur posés par la démonstration. */
    public const MARKER = 'demo.solar_prices';

    public static function solarPricesActive(): bool
    {
        return (bool) app(SettingsRepository::class)->get(self::MARKER);
    }

    /** @return array<string, int> nombre d'éléments par type */
    public function load(): array
    {
        return DB::transaction(function () {
            $counts = [
                'price_items' => $this->priceItems(),
                'products' => $this->products(),
                'case_studies' => $this->caseStudies(),
                'posts' => $this->posts(),
            ];
            $counts['solar_prices'] = $this->solarPrices();
            app(SettingsRepository::class)->flush();

            return $counts;
        });
    }

    /** @return array<string, int> nombre d'éléments supprimés par type */
    public function remove(): array
    {
        return DB::transaction(function () {
            $counts = [];
            foreach (['price_items' => PriceItem::class, 'products' => Product::class, 'case_studies' => CaseStudy::class, 'posts' => Post::class] as $key => $model) {
                $counts[$key] = $model::query()->where('is_demo', true)->delete();
            }

            // Prix du simulateur : retirés seulement s'ils n'ont pas été modifiés depuis (sinon ce sont de vrais prix saisis).
            $removed = 0;
            if (Setting::query()->where('key', self::MARKER)->exists()) {
                foreach (self::SOLAR_PRICES as $key => $value) {
                    $row = Setting::query()->where('key', $key)->first();
                    if ($row && (float) $row->value === (float) $value) {
                        $row->delete();
                        $removed++;
                    }
                }
                Setting::query()->where('key', self::MARKER)->delete();
            }
            $counts['solar_prices'] = $removed;

            // Illustrations de la démo : uniquement celles que load() a copiées dans MEDIA_DIR (jamais la médiathèque réelle).
            $counts['images'] = 0;
            Media::query()->where('path', 'like', self::MEDIA_DIR.'/%')->get()
                ->each(function (Media $m) use (&$counts) {
                    $m->delete();
                    $counts['images']++;
                });
            app(SettingsRepository::class)->flush();

            return $counts;
        });
    }

    private function priceItems(): int
    {
        $items = [
            ['DEMO-PV-450', 'solaire', 'Panneau photovoltaïque 450 Wc (prix fictif)', 'u', 150],
            ['DEMO-BAT-5K', 'solaire', 'Batterie lithium 5 kWh (prix fictif)', 'u', 1200],
            ['DEMO-OND-5K', 'solaire', 'Onduleur hybride 5 kVA (prix fictif)', 'u', 900],
            ['DEMO-INST-PV', 'solaire', 'Frais d\'installation solaire (prix fictif)', 'forfait', 350],
            ['DEMO-MO-H', 'electricite', 'Main-d\'œuvre électricien (prix fictif)', 'h', 15],
            ['DEMO-TAB-ELEC', 'electricite', 'Tableau électrique 12 modules posé (prix fictif)', 'u', 180],
            ['DEMO-CAB-RJ45', 'informatique', 'Point réseau RJ45 posé (prix fictif)', 'u', 35],
            ['DEMO-CAM-IP', 'electronique', 'Caméra IP posée et configurée (prix fictif)', 'u', 120],
            ['DEMO-MAINT-VISITE', 'maintenance', 'Visite de maintenance préventive (prix fictif)', 'forfait', 60],
        ];
        foreach ($items as [$code, $domain, $name, $unit, $price]) {
            PriceItem::query()->updateOrCreate(['code' => $code], [
                'domain' => $domain, 'name' => self::PREFIX.$name, 'unit' => $unit,
                'unit_price' => $price, 'currency' => 'USD', 'is_active' => true, 'is_demo' => true,
            ]);
        }

        return count($items);
    }

    private function products(): int
    {
        $note = ['fr' => '<p><strong>Produit de démonstration.</strong> Le prix affiché est fictif et ne constitue pas une offre.</p>', 'en' => '<p><strong>Demo product.</strong> The price shown is fictitious and is not an offer.</p>'];
        $products = [
            ['DEMO-KIT-3K', 'solaire', 'kit-solaire-3-kva', 'solar-kit-3-kva', 'Kit solaire 3 kVA (prix fictif)', '3 kVA solar kit (fictitious price)', 2950,
                'Ensemble pour une maison : panneaux, batterie lithium, onduleur hybride, protections et câblage.', 'Package for a home: panels, lithium battery, hybrid inverter, protections and wiring.',
                [['Onduleur', '3 kVA hybride', '3 kVA hybrid', 'Inverter'], ['Panneaux', '4 × 450 Wc', '4 × 450 Wp', 'Panels'], ['Batterie', '5 kWh lithium', '5 kWh lithium', 'Battery']]],
            ['DEMO-PV-450', 'solaire', 'panneau-450-wc', 'panel-450-wp', 'Panneau photovoltaïque 450 Wc (prix fictif)', '450 Wp solar panel (fictitious price)', 150,
                'Panneau monocristallin pour installations résidentielles et professionnelles.', 'Monocrystalline panel for residential and commercial systems.',
                [['Puissance', '450 Wc', '450 Wp', 'Power'], ['Technologie', 'Monocristallin', 'Monocrystalline', 'Technology']]],
            ['DEMO-BAT-5K', 'solaire', 'batterie-lithium-5-kwh', 'lithium-battery-5-kwh', 'Batterie lithium 5 kWh (prix fictif)', '5 kWh lithium battery (fictitious price)', 1200,
                'Batterie LiFePO4 pour le stockage de l\'énergie solaire.', 'LiFePO4 battery for solar energy storage.',
                [['Capacité', '5 kWh', '5 kWh', 'Capacity'], ['Tension', '48 V', '48 V', 'Voltage']]],
            ['DEMO-STAB-5K', 'electricite', 'stabilisateur-5-kva', 'voltage-stabiliser-5-kva', 'Stabilisateur de tension 5 kVA (prix fictif)', '5 kVA voltage stabiliser (fictitious price)', 240,
                'Protège les appareils contre les variations de tension du réseau.', 'Protects appliances against mains voltage fluctuations.',
                [['Puissance', '5 kVA', '5 kVA', 'Power']]],
            ['DEMO-ROUTEUR', 'informatique', 'routeur-wifi-professionnel', 'business-wifi-router', 'Routeur Wi-Fi professionnel (prix fictif)', 'Business Wi-Fi router (fictitious price)', 95,
                'Routeur pour petits bureaux, avec gestion des accès invités.', 'Router for small offices, with guest access management.',
                [['Norme', 'Wi-Fi 6', 'Wi-Fi 6', 'Standard']]],
            ['DEMO-CAM-IP', 'securite', 'camera-ip-exterieure', 'outdoor-ip-camera', 'Caméra IP extérieure (prix fictif)', 'Outdoor IP camera (fictitious price)', 85,
                'Caméra de surveillance étanche avec vision de nuit.', 'Weatherproof surveillance camera with night vision.',
                [['Résolution', '4 Mpx', '4 MP', 'Resolution']]],
        ];
        $images = ['DEMO-KIT-3K' => 'produit-kit-solaire', 'DEMO-PV-450' => 'produit-panneau-450', 'DEMO-BAT-5K' => 'produit-batterie',
            'DEMO-STAB-5K' => 'produit-stabilisateur', 'DEMO-ROUTEUR' => 'produit-routeur', 'DEMO-CAM-IP' => 'produit-camera'];
        foreach ($products as [$sku, $category, $slugFr, $slugEn, $nameFr, $nameEn, $price, $descFr, $descEn, $specs]) {
            $product = Product::query()->updateOrCreate(['sku' => $sku], [
                'category' => $category, 'brand' => null,
                'slug' => ['fr' => 'demo-'.$slugFr, 'en' => 'demo-'.$slugEn],
                'name' => ['fr' => self::PREFIX.$nameFr, 'en' => self::PREFIX.$nameEn],
                'description' => ['fr' => '<p>'.$descFr.'</p>'.$note['fr'], 'en' => '<p>'.$descEn.'</p>'.$note['en']],
                'specs' => [
                    'fr' => array_map(fn ($s) => ['label' => $s[0], 'value' => $s[1]], $specs),
                    'en' => array_map(fn ($s) => ['label' => $s[3], 'value' => $s[2]], $specs),
                ],
                'price' => $price, 'currency' => 'USD', 'show_price' => true,
                'status' => 'published', 'publish_at' => null, 'unpublish_at' => null, 'is_demo' => true,
            ]);
            $this->illustrate($product, $images[$sku], $nameFr, $nameEn);
        }

        return count($products);
    }

    private function caseStudies(): int
    {
        $disclaimer = ['fr' => '<p><em>Exemple fictif présenté à titre de démonstration : ce chantier n\'a pas été réalisé.</em></p>', 'en' => '<p><em>Fictitious example shown for demonstration: this project was not carried out.</em></p>'];
        $cases = [
            ['realisation', 'solaire', 'installation-solaire-villa', 'solar-system-villa', 'Exemple : installation solaire 5 kVA pour une villa', 'Example: 5 kVA solar system for a villa',
                'Alimentation de secours solaire pour l\'éclairage, le froid et les équipements de bureau d\'une villa.', 'Solar backup power for lighting, refrigeration and office equipment in a villa.',
                'Coupures fréquentes du réseau, groupe électrogène coûteux en carburant.', 'Frequent grid outages and a fuel-hungry generator.',
                'Étude des consommations, 10 panneaux de 450 Wc, onduleur hybride 5 kVA, 10 kWh de batteries lithium, protections et mise à la terre.', 'Load study, 10 × 450 Wp panels, 5 kVA hybrid inverter, 10 kWh lithium batteries, protections and earthing.',
                'Autonomie de nuit pour les usages essentiels et groupe électrogène utilisé seulement en secours.', 'Night-time autonomy for essential loads; the generator is only used as a backup.', 120],
            ['realisation', 'electricite', 'renovation-tableau-electrique', 'switchboard-renovation', 'Exemple : rénovation du tableau électrique d\'un immeuble de bureaux', 'Example: switchboard renovation in an office building',
                'Remise aux normes du tableau général et des circuits d\'un étage de bureaux.', 'Bringing the main switchboard and one office floor up to standard.',
                'Disjonctions répétées et absence de différentiels.', 'Repeated tripping and no residual-current devices.',
                'Diagnostic, nouveau tableau, différentiels 30 mA, repérage des circuits et contrôle de la terre.', 'Inspection, new switchboard, 30 mA RCDs, circuit labelling and earth testing.',
                'Installation plus sûre et documentée, plan électrique remis au client.', 'Safer, documented installation; electrical plan handed over.', 75],
            ['realisation', 'informatique', 'reseau-informatique-pme', 'sme-network', 'Exemple : réseau informatique et Wi-Fi d\'une PME', 'Example: network and Wi-Fi for a small business',
                'Câblage structuré, baie réseau et Wi-Fi pour 20 postes.', 'Structured cabling, network rack and Wi-Fi for 20 workstations.',
                'Connexion lente et câbles non repérés.', 'Slow connection and unlabelled cables.',
                'Câblage catégorie 6, baie 12U, commutateur administrable, bornes Wi-Fi et sauvegarde.', 'Category 6 cabling, 12U rack, managed switch, Wi-Fi access points and backup.',
                'Réseau stable, documentation des prises et des accès remise au client.', 'Stable network, outlet and access documentation handed over.', 40],
            ['projet', 'automatisation', 'pompage-solaire-automatise', 'automated-solar-pumping', 'Exemple : projet de pompage solaire automatisé', 'Example: automated solar water pumping project',
                'Projet type de pompage alimenté par panneaux solaires avec commande automatique du niveau d\'eau.', 'Typical solar-powered pumping project with automatic water-level control.',
                'Besoin d\'eau régulier sans raccordement fiable au réseau.', 'Regular water needs without a reliable grid connection.',
                'Pompe solaire, variateur, capteurs de niveau et coffret de commande.', 'Solar pump, drive, level sensors and control panel.',
                'Remplissage automatique du réservoir pendant les heures d\'ensoleillement.', 'Automatic tank filling during sunshine hours.', 10],
        ];
        foreach ($cases as [$kind, $domain, $slugFr, $slugEn, $titleFr, $titleEn, $sumFr, $sumEn, $ctxFr, $ctxEn, $solFr, $solEn, $resFr, $resEn, $daysAgo]) {
            $image = ['installation-solaire-villa' => 'realisation-villa-solaire', 'renovation-tableau-electrique' => 'realisation-tableau-electrique',
                'reseau-informatique-pme' => 'realisation-reseau-pme', 'pompage-solaire-automatise' => 'projet-pompage-solaire'][$slugFr];
            $cs = CaseStudy::query()->where('is_demo', true)->where('slug->fr', 'demo-'.$slugFr)->first() ?? new CaseStudy;
            $cs->fill([
                'kind' => $kind, 'domain' => $domain,
                'slug' => ['fr' => 'demo-'.$slugFr, 'en' => 'demo-'.$slugEn],
                'title' => ['fr' => self::PREFIX.$titleFr, 'en' => self::PREFIX.$titleEn],
                'summary' => ['fr' => $sumFr, 'en' => $sumEn],
                'context' => ['fr' => $disclaimer['fr'].'<p>'.$ctxFr.'</p>', 'en' => $disclaimer['en'].'<p>'.$ctxEn.'</p>'],
                'solution' => ['fr' => '<p>'.$solFr.'</p>', 'en' => '<p>'.$solEn.'</p>'],
                'results' => ['fr' => '<p>'.$resFr.'</p>', 'en' => '<p>'.$resEn.'</p>'],
                'location' => 'Kinshasa',
                'completed_on' => now()->subDays($daysAgo)->toDateString(),
                'client_id' => null, 'client_display_name' => null, 'client_consent' => false, 'consent_document_path' => null,
                'status' => 'published', 'publish_at' => null, 'unpublish_at' => null, 'is_demo' => true,
            ])->save();
            $this->illustrate($cs, $image, $titleFr, $titleEn);
        }

        return count($cases);
    }

    private function posts(): int
    {
        $posts = [
            ['bien-dimensionner-installation-solaire', 'sizing-a-solar-system', 'Bien dimensionner une installation solaire', 'How to size a solar system',
                'Les trois questions à se poser avant de demander un devis solaire.', 'Three questions to ask before requesting a solar quote.',
                '<p>Listez vos appareils, leur puissance et leurs heures d\'utilisation, de jour comme de nuit. Distinguez les usages essentiels (éclairage, froid, informatique) des usages de confort. Enfin, choisissez l\'autonomie souhaitée en cas de coupure.</p><p>Le simulateur du site donne une première estimation ; une visite technique reste indispensable.</p>',
                '<p>List your appliances, their power and their hours of use, day and night. Separate essential loads (lighting, refrigeration, IT) from comfort loads. Finally, choose the autonomy you want during outages.</p><p>The website simulator gives a first estimate; a site visit remains essential.</p>', 3],
            ['securite-electrique-maison', 'electrical-safety-at-home', 'Cinq gestes pour la sécurité électrique à la maison', 'Five steps for electrical safety at home',
                'Différentiel, mise à la terre, multiprises : les bons réflexes.', 'RCDs, earthing, power strips: good habits.',
                '<p>Faites vérifier la présence d\'un disjoncteur différentiel 30 mA et d\'une mise à la terre. Évitez les multiprises en cascade, remplacez les câbles abîmés et coupez le courant avant toute intervention.</p>',
                '<p>Have a 30 mA residual-current device and proper earthing checked. Avoid daisy-chained power strips, replace damaged cables and switch off the power before any work.</p>', 8],
        ];
        $note = ['fr' => '<p><em>Article de démonstration, à remplacer par les publications d\'ELECINFO.</em></p>', 'en' => '<p><em>Demo article, to be replaced by ELECINFO\'s own posts.</em></p>'];
        foreach ($posts as [$slugFr, $slugEn, $titleFr, $titleEn, $exFr, $exEn, $bodyFr, $bodyEn, $daysAgo]) {
            $post = Post::query()->where('is_demo', true)->where('slug->fr', 'demo-'.$slugFr)->first() ?? new Post;
            $post->fill([
                'slug' => ['fr' => 'demo-'.$slugFr, 'en' => 'demo-'.$slugEn],
                'title' => ['fr' => self::PREFIX.$titleFr, 'en' => self::PREFIX.$titleEn],
                'excerpt' => ['fr' => $exFr, 'en' => $exEn],
                'body' => ['fr' => $note['fr'].$bodyFr, 'en' => $note['en'].$bodyEn],
                'status' => 'published', 'publish_at' => now()->subDays($daysAgo), 'unpublish_at' => null, 'is_demo' => true,
            ])->save();
            $image = ['bien-dimensionner-installation-solaire' => 'article-dimensionner-solaire', 'securite-electrique-maison' => 'article-securite-electrique'][$slugFr];
            $this->illustrate($post, $image, $titleFr, $titleEn);
        }

        return count($posts);
    }

    /**
     * Associe une image de démonstration à l'élément, sauf s'il a déjà une image
     * (une image réelle choisie dans la médiathèque n'est jamais remplacée). Idempotent.
     * Réalisations et articles : la photo libre de droits si elle existe, sinon l'illustration.
     * Produits : l'illustration en image principale, la photo ajoutée à la galerie.
     */
    private function illustrate(Model $model, string $file, string $altFr, string $altEn): void
    {
        $photo = base_path(self::PHOTOS_DIR.'/'.$file.'.jpg');
        $hasPhoto = is_file($photo);
        $isProduct = $model instanceof Product;

        if (! ($model->image_id && Media::query()->whereKey($model->image_id)->exists())) {
            $media = ($hasPhoto && ! $isProduct)
                ? $this->storeMedia($photo, $file.'-photo', $altFr, $altEn, true)
                : $this->storeMedia(base_path(self::IMAGES_DIR.'/'.$file.'.jpg'), $file, $altFr, $altEn, false);
            if ($media) {
                $model->forceFill(['image_id' => $media->id])->save();
            }
        }

        if ($isProduct && $hasPhoto && ! $model->files()->where('kind', 'image')->whereHas('media', fn ($q) => $q->where('path', 'like', self::MEDIA_DIR.'/%'))->exists()) {
            if ($media = $this->storeMedia($photo, $file.'-photo', $altFr, $altEn, true)) {
                $model->files()->create(['kind' => 'image', 'media_id' => $media->id, 'position' => 1]);
            }
        }
    }

    /** Copie un fichier de démonstration dans la médiathèque (WebP en plusieurs largeurs, sinon JPEG tel quel). */
    private function storeMedia(string $source, string $name, string $altFr, string $altEn, bool $photo): ?Media
    {
        if (! is_file($source)) {
            return null;
        }
        $stored = self::MEDIA_DIR.'/'.$name.'-'.substr(md5_file($source), 0, 8).'.jpg';
        $disk = Storage::disk('public');
        $disk->put($stored, file_get_contents($source));
        try {
            $attributes = app(MediaProcessor::class)->process($stored);
        } catch (\Throwable) {
            // Serveur sans WebP : on garde le JPEG tel quel plutôt que de bloquer le chargement de la démo.
            $disk->put($stored, file_get_contents($source));
            [$w, $h] = getimagesize($source) ?: [null, null];
            $attributes = ['path' => $stored, 'variants' => [], 'mime' => 'image/jpeg', 'size' => $disk->size($stored), 'width' => $w, 'height' => $h];
        }

        return Media::query()->create([
            ...$attributes,
            'alt' => $photo
                ? ['fr' => 'Photo d\'illustration : '.$altFr, 'en' => 'Illustrative photo: '.$altEn]
                : ['fr' => 'Illustration : '.$altFr, 'en' => 'Illustration: '.$altEn],
            'credit' => $photo ? 'Photo d\'illustration Pexels (licence libre), sans lien avec ELECINFO' : 'Illustration ELECINFO (démonstration)',
        ]);
    }

    /** Pose les prix fictifs du simulateur, sauf si de vrais prix ont déjà été saisis. */
    private function solarPrices(): int
    {
        $set = 0;
        foreach (self::SOLAR_PRICES as $key => $value) {
            $current = Setting::query()->where('key', $key)->value('value');
            if ($current === null || $current === '' || (float) $current === (float) $value) {
                Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
                $set++;
            }
        }
        if ($set === count(self::SOLAR_PRICES)) {
            Setting::query()->updateOrCreate(['key' => self::MARKER], ['value' => true]);

            return $set;
        }
        // Prix réels partiellement saisis : on ne mélange pas, on annule ce qui vient d'être posé.
        foreach (self::SOLAR_PRICES as $key => $value) {
            if ((float) Setting::query()->where('key', $key)->value('value') === (float) $value) {
                Setting::query()->where('key', $key)->delete();
            }
        }

        return 0;
    }
}
