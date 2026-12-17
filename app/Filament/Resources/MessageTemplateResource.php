<?php

namespace App\Filament\Resources;

use App\Messaging\WhatsAppCloud;
use App\Models\MessageTemplate;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Modèles SMS et WhatsApp par événement (M17). Les canaux restent coupés tant qu'ils ne sont pas activés sur le serveur. */
class MessageTemplateResource extends BaseResource
{
    protected static ?string $model = MessageTemplate::class;

    protected static ?string $viewPermission = 'messaging.manage';

    protected static ?string $managePermission = 'messaging.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Communication';

    protected static ?string $navigationLabel = 'Modèles SMS et WhatsApp';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?string $modelLabel = 'modèle de message';

    protected static ?string $pluralModelLabel = 'modèles de message';

    protected static ?int $navigationSort = 3;

    public static function canCreate(): bool
    {
        return false; // un modèle par événement géré par la plateforme
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('SMS')->description(fn () => config('messaging.sms.enabled') ? 'Canal SMS actif.' : 'Canal SMS désactivé sur le serveur : les messages sont journalisés « non envoyés ».')->schema([
                Toggle::make('sms_enabled')->label('Envoyer un SMS pour cet événement'),
                Textarea::make('sms_body.fr')->label('Texte (FR)')->rows(2)->maxLength(320)->helperText('Variables : :reference, :date, :time, :total, :amount, :equipment, :milestone selon l\'événement. 160 caractères = 1 SMS.'),
                Textarea::make('sms_body.en')->label('Texte (EN)')->rows(2)->maxLength(320),
            ]),
            Section::make('WhatsApp Business')->description(fn () => app(WhatsAppCloud::class)->configured() ? 'Canal WhatsApp actif.' : 'Canal WhatsApp désactivé sur le serveur.')->schema([
                TextInput::make('whatsapp_template')->label('Nom du modèle approuvé chez Meta')->maxLength(120)->alphaDash(),
                TagsInput::make('whatsapp_params')->label('Variables du modèle, dans l\'ordre {{1}}, {{2}}…')->placeholder('reference'),
                Toggle::make('whatsapp_approved')->label('Modèle approuvé par Meta'),
                Toggle::make('whatsapp_enabled')->label('Envoyer par WhatsApp (clients ayant donné leur accord)'),
            ])->columns(2),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('label')->label('Événement')->weight('bold'),
            IconColumn::make('sms_enabled')->label('SMS')->boolean(),
            TextColumn::make('sms_body')->label('Texte SMS (FR)')->getStateUsing(fn (MessageTemplate $record) => $record->sms_body['fr'] ?? null)->limit(70)->wrap(),
            IconColumn::make('whatsapp_enabled')->label('WhatsApp')->boolean(),
            TextColumn::make('whatsapp_template')->label('Modèle WhatsApp')->placeholder('—')->description(fn (MessageTemplate $record) => $record->whatsapp_template ? ($record->whatsapp_approved ? 'Approuvé' : 'Non approuvé') : null),
        ])->recordActions([EditAction::make()]);
    }
}
