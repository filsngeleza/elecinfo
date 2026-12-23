<?php

namespace App\Filament\Pages;

use App\Services\Audit;
use App\Services\SettingsRepository;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;

/**
 * Paramètres modifiables sans déploiement : coordonnées, règles des devis, hypothèses et prix du simulateur.
 * Une valeur vide reprend la valeur par défaut de config/elecinfo.php.
 */
class Settings extends Page
{
    protected static string|\UnitEnum|null $navigationGroup = 'Administration';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationLabel = 'Paramètres';

    protected static ?string $title = 'Paramètres';

    protected static ?int $navigationSort = 3;

    public ?array $data = [];

    /** Clés éditables => chemin dans config/elecinfo.php. */
    public const KEYS = [
        'company.address' => 'company.address', 'company.city' => 'company.city', 'company.email' => 'company.email', 'company.email_alt' => 'company.email_alt',
        'company.whatsapp' => 'company.whatsapp', 'company.rccm' => 'company.rccm', 'company.id_nat' => 'company.id_nat', 'company.nif' => 'company.nif',
        'quote_approval_threshold' => 'quote_approval_threshold', 'quote_max_discount_without_approval' => 'quote_max_discount_without_approval',
        'quote_validity_days' => 'quote_validity_days', 'quote_deposit_pct' => 'quote_deposit_pct',
        'warranties.panels' => 'warranties.panels', 'warranties.inverter' => 'warranties.inverter', 'warranties.batteries' => 'warranties.batteries', 'warranties.workmanship' => 'warranties.workmanship',
        'payment.bank' => 'payment.bank', 'payment.mobile_money' => 'payment.mobile_money', 'vat_rate' => 'vat_rate', 'quote_terms' => 'quote_terms', 'technician_hourly_cost' => 'technician_hourly_cost',
        'invoice_payment_days' => 'invoice_payment_days', 'vat_validated_by' => 'vat_validated_by', 'dunning_days' => 'dunning_days', 'ai_assistant_enabled' => 'ai_assistant_enabled',
        'credit.hidden' => 'credit.hidden', 'credit.label_fr' => 'credit.label_fr', 'credit.label_en' => 'credit.label_en', 'credit.name' => 'credit.name', 'credit.url' => 'credit.url',
        'solar.peak_sun_hours' => 'solar.peak_sun_hours', 'solar.losses' => 'solar.losses', 'solar.panel_wp' => 'solar.panel_wp',
        'solar.simultaneity' => 'solar.simultaneity', 'solar.surge_factor' => 'solar.surge_factor',
        'solar.price_per_wp' => 'solar.price_per_wp', 'solar.price_per_kwh_battery' => 'solar.price_per_kwh_battery', 'solar.price_per_kva_inverter' => 'solar.price_per_kva_inverter',
    ];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public function mount(): void
    {
        $repo = app(SettingsRepository::class);
        $stored = $repo->all();
        $state = [];
        foreach (self::KEYS as $key => $cfg) {
            Arr::set($state, $key, $stored[$key] ?? null);
        }
        $state['company']['phones'] = array_values($stored['company.phones'] ?? []);
        $this->form->fill($state);
    }

    protected function defaultFor(string $key): string
    {
        $v = config('elecinfo.'.self::KEYS[$key]);

        return 'Par défaut : '.(is_null($v) || $v === '' ? 'non renseigné' : (is_array($v) ? implode(', ', $v) : $v));
    }

    public function form(Schema $schema): Schema
    {
        $t = fn (string $key, string $label) => TextInput::make($key)->label($label)->placeholder($this->defaultFor($key));

        return $schema->statePath('data')->components([
            Section::make('Coordonnées de l\'entreprise')->description('Affichées dans le pied de page, la page Contact, les devis PDF et les données structurées.')->schema([
                $t('company.address', 'Adresse'),
                $t('company.city', 'Ville'),
                $t('company.email', 'E-mail principal')->email(),
                $t('company.email_alt', 'E-mail secondaire')->email(),
                $t('company.whatsapp', 'WhatsApp (format international)')->regex('/^\+?[0-9 ]{8,20}$/'),
                Repeater::make('company.phones')->label('Téléphones')->simple(TextInput::make('number')->tel()->required())->defaultItems(0)
                    ->helperText('Vide = '.implode(', ', config('elecinfo.company.phones'))),
                $t('company.rccm', 'RCCM'),
                $t('company.id_nat', 'Identification nationale'),
                $t('company.nif', 'NIF'),
            ])->columns(2),
            Section::make('Signature en bas de page')->description('Mention du concepteur du site, affichée au bas de toutes les pages publiques. Un champ vide reprend la valeur par défaut.')->schema([
                $t('credit.label_fr', 'Texte (français)')->maxLength(60),
                $t('credit.label_en', 'Texte (anglais)')->maxLength(60),
                $t('credit.name', 'Nom affiché')->maxLength(60),
                $t('credit.url', 'Adresse du site')->maxLength(190)->regex('/^https?:\/\/[^\s\/]+\S*$/i')
                    ->validationMessages(['regex' => 'L\'adresse doit commencer par http:// ou https://.']),
                Toggle::make('credit.hidden')->label('Masquer la signature')->columnSpanFull(),
            ])->columns(2),
            Section::make('Devis')->schema([
                $t('quote_approval_threshold', 'Seuil de validation (USD HT)')->numeric()->minValue(0),
                $t('quote_max_discount_without_approval', 'Remise maximale sans validation (%)')->numeric()->minValue(0)->maxValue(100),
                $t('quote_validity_days', 'Durée de validité (jours)')->integer()->minValue(1)->maxValue(365),
                $t('quote_deposit_pct', 'Acompte à la commande (%)')->numeric()->minValue(0)->maxValue(100),
                $t('vat_rate', 'TVA par défaut (%)')->numeric()->minValue(0)->maxValue(100),
                $t('technician_hourly_cost', 'Coût horaire d\'un technicien (USD)')->numeric()->minValue(0)->helperText('Sert à chiffrer les heures pointées sur le terrain et à les reporter dans le coût des projets. Vide = heures non chiffrées.'),
                $t('warranties.panels', 'Garantie panneaux')->helperText('Ex. « 12 ans produit, 25 ans performance ». Vide = selon le fabricant.'),
                $t('warranties.inverter', 'Garantie onduleur'),
                $t('warranties.batteries', 'Garantie batteries'),
                $t('warranties.workmanship', 'Garantie main-d\'œuvre'),
                Textarea::make('payment.bank')->label('Virement bancaire (banque, titulaire, n° de compte)')->rows(2)->helperText('Vide = non imprimé sur les devis.'),
                Textarea::make('payment.mobile_money')->label('Mobile money (opérateur et numéro)')->rows(2),
                Textarea::make('quote_terms')->label('Conditions générales imprimées sur les devis')->rows(4)->columnSpanFull(),
            ])->columns(2),
            Section::make('Finance')->schema([
                $t('invoice_payment_days', 'Échéance des factures (jours après émission)')->integer()->minValue(0)->maxValue(365),
                $t('dunning_days', 'Relances des factures échues (jours après l\'échéance)')->placeholder('Par défaut : 1, 15, 30')
                    ->helperText('Jours séparés par des virgules. Laisser vide pour les valeurs par défaut ; « 0 » désactive les relances.')->regex('/^[0-9 ,;]*$/'),
                $t('vat_validated_by', 'TVA validée par (expert-comptable, date)')->maxLength(190)
                    ->helperText('Le taux et les règles de TVA doivent être validés par un expert-comptable en RDC avant la mise en production. Tant que ce champ est vide, la liste des factures l\'affiche.'),
            ])->columns(2),
            Section::make('Aide automatique')->description('Fonctions locales, sans service d\'IA externe ni abonnement.')->schema([
                Toggle::make('ai_assistant_enabled')->label('Afficher l\'assistant sur le site public')
                    ->helperText('L\'assistant répond uniquement avec les contenus publiés du site et oriente vers un conseiller sinon. Désactivé par défaut.'),
            ]),
            Section::make('Simulateur solaire')->description('Hypothèses de calcul et prix indicatifs. Sans les trois prix, le simulateur n\'affiche pas de budget.')->schema([
                $t('solar.peak_sun_hours', 'Ensoleillement (heures équivalentes / jour)')->numeric()->minValue(1)->maxValue(8),
                $t('solar.losses', 'Pertes globales (0 à 0,5)')->numeric()->minValue(0)->maxValue(0.5),
                $t('solar.panel_wp', 'Puissance d\'un panneau (Wc)')->integer()->minValue(50)->maxValue(1000),
                $t('solar.simultaneity', 'Coefficient de simultanéité')->numeric()->minValue(0.1)->maxValue(1),
                $t('solar.surge_factor', 'Marge de démarrage onduleur')->numeric()->minValue(1)->maxValue(3),
                $t('solar.price_per_wp', 'Prix installé par Wc (USD)')->numeric()->minValue(0),
                $t('solar.price_per_kwh_battery', 'Prix par kWh de batterie (USD)')->numeric()->minValue(0),
                $t('solar.price_per_kva_inverter', 'Prix par kVA d\'onduleur (USD)')->numeric()->minValue(0),
            ])->columns(2),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label('Enregistrer')->submit('save')])]),
        ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $repo = app(SettingsRepository::class);
        $before = $repo->all();
        $changed = [];
        foreach (array_keys(self::KEYS) as $key) {
            $value = Arr::get($state, $key);
            $value = is_string($value) ? trim($value) : $value;
            if (($before[$key] ?? null) != $value) {
                $repo->set($key, $value === '' ? null : $value);
                $changed[] = $key;
            }
        }
        $phones = collect(Arr::get($state, 'company.phones', []))->map(fn ($p) => is_array($p) ? ($p['number'] ?? null) : $p)->filter()->values()->all();
        if (($before['company.phones'] ?? []) != $phones) {
            $repo->set('company.phones', $phones ?: null);
            $changed[] = 'company.phones';
        }
        if ($changed) {
            Audit::log('settings.updated', null, ['keys' => $changed]);
        }
        Notification::make()->title($changed ? 'Paramètres enregistrés.' : 'Aucune modification.')->success()->send();
    }
}
