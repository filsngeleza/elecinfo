<?php

namespace App\Filament\Pages;

use App\Services\Audit;
use App\Services\SettingsRepository;
use App\Services\SocialPublisher;
use App\Social\Credentials;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/** Diffusion automatique des contenus du site sur Facebook, Instagram et LinkedIn : réseaux actifs, hashtags, langue. */
class SocialSettings extends Page
{
    protected static string|\UnitEnum|null $navigationGroup = 'Site web';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-share';

    protected static ?string $navigationLabel = 'Réseaux sociaux';

    protected static ?string $title = 'Réseaux sociaux';

    protected static ?string $slug = 'reseaux-sociaux';

    protected static ?int $navigationSort = 9;

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('cms.manage') ?? false;
    }

    public function mount(): void
    {
        $publisher = app(SocialPublisher::class);
        $all = app(SettingsRepository::class)->all();
        $state = ['hashtags' => $all['social.hashtags'] ?? null, 'locale' => $publisher->locale()];
        foreach (array_keys($publisher->networks()) as $key) {
            $state[$key] = $publisher->isEnabled($key);
        }
        foreach (array_keys(Credentials::FIELDS) as $key) {
            if (! in_array($key, Credentials::SECRET, true)) {
                $state['cred'][str_replace('.', '_', $key)] = Credentials::get($key);
            }
        }
        $this->form->fill($state);
    }

    public function form(Schema $schema): Schema
    {
        $publisher = app(SocialPublisher::class);
        $creds = [];
        foreach (Credentials::FIELDS as $key => $label) {
            $secret = in_array($key, Credentials::SECRET, true);
            $field = TextInput::make('cred.'.str_replace('.', '_', $key))->label($label)->maxLength(1000)
                ->disabled(Credentials::fromEnv($key))->dehydrated(! Credentials::fromEnv($key));
            if (Credentials::fromEnv($key)) {
                $field->helperText('Défini dans le fichier .env du serveur.');
            } elseif ($secret) {
                $field->password()->revealable(false)->autocomplete('new-password')
                    ->placeholder(filled(app(SettingsRepository::class)->all()['social.cred.'.$key] ?? null) ? '•••••••• enregistré (laisser vide pour le conserver)' : 'Coller le jeton ici');
            }
            $creds[] = $field;
        }
        $toggles = [];
        foreach ($publisher->networks() as $key => $network) {
            $toggles[] = Toggle::make($key)->label('Publier sur '.$network->label())
                ->disabled(! $network->configured())
                ->helperText($network->configured() ? 'Compte relié.' : 'Pas encore relié : renseigner ses identifiants dans « Comptes reliés » ci-dessous.');
        }

        return $schema->statePath('data')->components([
            Section::make('Fonctionnement')->description(
                'Chaque article (Actualités) et chaque réalisation publiés sur le site sont publiés automatiquement sur les réseaux cochés ci-dessous, '
                .'dès qu\'ils deviennent visibles (immédiatement ou à la date de publication programmée). La case « Diffuser automatiquement » '
                .'de chaque contenu permet de l\'exclure. Les exemples fictifs [DÉMO] ne sont jamais diffusés. Le suivi est dans « Diffusions ».'
            )->schema($toggles)->columns(3),
            Section::make('Comptes reliés')->description('Identifiants fournis par Meta (Facebook, Instagram) et LinkedIn : la marche à suivre est dans docs/reseaux-sociaux.md. Les jetons sont enregistrés chiffrés et ne sont jamais réaffichés.')
                ->visible(fn () => auth()->user()?->can('settings.manage'))->schema($creds)->columns(2)->collapsible(),
            Section::make('Contenu des publications')->schema([
                TextInput::make('hashtags')->label('Hashtags ajoutés à chaque publication')->maxLength(200)
                    ->placeholder('ELECINFO Kinshasa EnergieSolaire RDC')->helperText('Séparés par des espaces, sans « # ». 10 au maximum.'),
                Select::make('locale')->label('Langue des publications')->options(config('elecinfo.locales'))->required()->default('fr'),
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
        $publisher = app(SocialPublisher::class);
        $values = [
            'social.hashtags' => trim((string) ($state['hashtags'] ?? '')) ?: null,
            'social.locale' => $state['locale'] ?? 'fr',
        ];
        foreach ($publisher->networks() as $key => $network) {
            if ($network->configured()) {
                $values['social.'.$key] = (bool) ($state[$key] ?? true);
            }
        }
        $repo = app(SettingsRepository::class);
        $changed = [];
        if (auth()->user()?->can('settings.manage')) {
            foreach (array_keys(Credentials::FIELDS) as $key) {
                $field = str_replace('.', '_', $key);
                if (Credentials::fromEnv($key) || ! array_key_exists($field, $state['cred'] ?? [])) {
                    continue;
                }
                $value = trim((string) ($state['cred'][$field] ?? ''));
                $secret = in_array($key, Credentials::SECRET, true);
                if ($secret && $value === '') {
                    continue; // jeton déjà enregistré conservé
                }
                if (! $secret && $value === (string) Credentials::get($key)) {
                    continue;
                }
                Credentials::store($key, $value);
                $changed[] = 'social.cred.'.$key;
            }
        }
        $before = $repo->all();
        foreach ($values as $key => $value) {
            if (($before[$key] ?? null) !== $value) {
                $repo->set($key, $value);
                $changed[] = $key;
            }
        }
        if ($changed) {
            Audit::log('settings.updated', null, ['keys' => $changed]);
        }
        Notification::make()->title($changed ? 'Réglages enregistrés.' : 'Aucune modification.')->success()->send();
        if ($changed) {
            $this->redirect(static::getUrl()); // rafraîchit l'état « Compte relié » des réseaux
        }
    }
}
