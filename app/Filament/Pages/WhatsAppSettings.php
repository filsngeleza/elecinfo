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
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $number = company('whatsapp');

        return $schema->statePath('data')->components([
            Section::make('Bouton')->description('Numéro utilisé : '.($number ?: 'aucun').' (modifiable dans Administration > Paramètres > Coordonnées).')->schema([
                Toggle::make('enabled')->label('Afficher le bouton WhatsApp sur le site public')->default(true),
                TextInput::make('bubble_delay')->label('Délai avant la bulle d\'invitation (secondes)')->integer()->minValue(-1)->maxValue(120)
                    ->placeholder('Par défaut : '.WhatsAppButton::DEFAULT_DELAY)
                    ->helperText('La bulle s\'affiche une fois par visite à côté du bouton. « -1 » = jamais de bulle.'),
            ])->columns(2),
            Section::make('Textes')->schema([
                Tr::tabs(fn (string $l) => [
                    Textarea::make("greeting.$l")->label('Bulle d\'invitation')->rows(2)->maxLength(160)
                        ->placeholder(__('Bonjour ! Un projet solaire, électrique ou informatique ? Écrivez-nous sur WhatsApp.', [], $l)),
                    Textarea::make("message.$l")->label('Message pré-rempli dans WhatsApp')->rows(2)->maxLength(300)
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
