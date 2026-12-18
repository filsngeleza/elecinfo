<?php

namespace App\Filament\Pages;

use App\Filament\Support\Tr;
use App\Services\Audit;
use App\Services\SettingsRepository;
use App\Support\WhatsAppButton;
use Filament\Actions\Action;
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

/** Réglages du bouton WhatsApp flottant du site public (textes, invitation, activation). */
class WhatsAppSettings extends Page
{
    protected static string|\UnitEnum|null $navigationGroup = 'Site web';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?string $navigationLabel = 'Bouton WhatsApp';

    protected static ?string $title = 'Bouton WhatsApp';

    protected static ?string $slug = 'bouton-whatsapp';

    protected static ?int $navigationSort = 8;

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('cms.manage') ?? false;
    }

    public function mount(): void
    {
        $all = app(SettingsRepository::class)->all();
        $this->form->fill([
            'enabled' => ($all['whatsapp.enabled'] ?? true) !== false,
            'bubble_delay' => $all['whatsapp.bubble_delay'] ?? null,
            'greeting' => is_array($all['whatsapp.greeting'] ?? null) ? $all['whatsapp.greeting'] : [],
            'message' => is_array($all['whatsapp.message'] ?? null) ? $all['whatsapp.message'] : [],
            'status' => is_array($all['whatsapp.status'] ?? null) ? $all['whatsapp.status'] : [],
            'show_call' => ($all['whatsapp.show_call'] ?? true) !== false,
            'quick_replies' => collect(is_array($all['whatsapp.quick_replies'] ?? null) ? $all['whatsapp.quick_replies'] : [])
                ->map(fn ($v) => implode("\n", (array) $v))->all(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $number = company('whatsapp');

        return $schema->statePath('data')->components([
            Section::make('Fenêtre de discussion')->description('Numéro WhatsApp utilisé : '.($number ?: 'aucun').'. Numéro d\'appel : le premier téléphone. Les deux se modifient dans Administration > Paramètres > Coordonnées.')->schema([
                Toggle::make('enabled')->label('Afficher le bouton WhatsApp sur le site public')->default(true),
                Toggle::make('show_call')->label('Afficher le bouton d\'appel dans l\'en-tête')->default(true),
                TextInput::make('bubble_delay')->label('Délai avant la pastille « 1 nouveau message » (secondes)')->integer()->minValue(-1)->maxValue(120)
                    ->placeholder('Par défaut : '.WhatsAppButton::DEFAULT_DELAY)
                    ->helperText('Une fois par visite, tant que la fenêtre n\'a pas été ouverte. « -1 » = jamais.'),
            ])->columns(2),
            Section::make('Textes')->schema([
                Tr::tabs(fn (string $l) => [
                    TextInput::make("status.$l")->label('Statut sous le nom')->maxLength(60)
                        ->placeholder(__('En ligne · Réponse sur WhatsApp', [], $l))
                        ->helperText('Ex. « En ligne · Répond rapidement ». N\'annoncez qu\'un délai que l\'équipe peut tenir.'),
                    Textarea::make("greeting.$l")->label('Message de bienvenue')->rows(3)->maxLength(300)
                        ->placeholder(__('Bonjour 👋 Bienvenue chez ELECINFO. Comment pouvons-nous vous aider aujourd\'hui ?', [], $l)),
                    Textarea::make("quick_replies.$l")->label('Messages rapides (un par ligne)')->rows(5)
                        ->placeholder(implode("\n", [
                            __('Bonjour ELECINFO, je souhaite obtenir des informations sur vos services.', [], $l),
                            __('Bonjour, je voudrais un devis pour une installation solaire.', [], $l),
                            __('Bonjour, je voudrais un devis pour une installation électrique.', [], $l),
                            __('Bonjour, j\'ai besoin d\'une intervention de dépannage.', [], $l),
                        ]))
                        ->helperText('Le visiteur clique sur un message pour le placer dans la zone de saisie. '.WhatsAppButton::MAX_QUICK_REPLIES.' au maximum. Vide = messages par défaut.'),
                    Textarea::make("message.$l")->label('Texte déjà saisi à l\'ouverture')->rows(2)->maxLength(300)
                        ->placeholder(__('Bonjour ELECINFO, je vous écris depuis la page « :page ».', [], $l))
                        ->helperText('« :page » est remplacé par le titre de la page consultée. Vide = texte par défaut.'),
                ], 'whatsapp'),
            ]),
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
        $clean = fn (?array $v) => array_filter(array_map(fn ($s) => is_string($s) ? trim($s) : null, $v ?? []), fn ($s) => $s !== null && $s !== '') ?: null;
        $values = [
            'whatsapp.enabled' => (bool) ($state['enabled'] ?? true),
            'whatsapp.bubble_delay' => ($state['bubble_delay'] ?? '') === '' || $state['bubble_delay'] === null ? null : (int) $state['bubble_delay'],
            'whatsapp.greeting' => $clean($state['greeting'] ?? []),
            'whatsapp.message' => $clean($state['message'] ?? []),
            'whatsapp.status' => $clean($state['status'] ?? []),
            'whatsapp.show_call' => (bool) ($state['show_call'] ?? true),
            'whatsapp.quick_replies' => collect($state['quick_replies'] ?? [])
                ->map(fn ($v) => array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $v)), fn ($l) => $l !== '')))
                ->filter()->all() ?: null,
        ];
        $repo = app(SettingsRepository::class);
        $before = $repo->all();
        $changed = [];
        foreach ($values as $key => $value) {
            if (($before[$key] ?? null) != $value) {
                $repo->set($key, $value);
                $changed[] = $key;
            }
        }
        if ($changed) {
            Audit::log('settings.updated', null, ['keys' => $changed]);
        }
        Notification::make()->title($changed ? 'Réglages enregistrés.' : 'Aucune modification.')->success()->send();
    }
}
