<?php

namespace App\Filament\Resources;

use App\Models\Campaign;
use App\Services\CampaignService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Campagnes e-mail ou SMS (M17) : uniquement vers les contacts consentants, désinscription immédiate. */
class CampaignResource extends BaseResource
{
    protected static ?string $model = Campaign::class;

    protected static ?string $viewPermission = 'campaigns.manage';

    protected static ?string $managePermission = 'campaigns.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Communication';

    protected static ?string $navigationLabel = 'Campagnes';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-megaphone';

    protected static ?string $modelLabel = 'campagne';

    protected static ?int $navigationSort = 2;

    public const STATUS_COLORS = ['draft' => 'gray', 'sending' => 'warning', 'sent' => 'success', 'cancelled' => 'danger'];

    public static function canEdit(Model $record): bool
    {
        return $record->status === 'draft' && parent::canEdit($record);
    }

    public static function canDelete(Model $record): bool
    {
        return $record->status === 'draft' && parent::canDelete($record);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextInput::make('name')->label('Nom interne')->required()->maxLength(190),
                Select::make('channel')->label('Canal')->options(['email' => 'E-mail', 'sms' => 'SMS'])->default('email')->required()->live()
                    ->helperText(fn () => config('messaging.sms.enabled') ? null : 'Le canal SMS est désactivé : une campagne SMS ne pourra pas être lancée.'),
                Select::make('audience')->label('Destinataires')->options(Campaign::AUDIENCES)->default('newsletter')->required()
                    ->helperText('Seuls les contacts ayant donné leur accord sont inclus ; l\'accord est revérifié à chaque envoi.'),
                Select::make('locale')->label('Langue')->options(config('elecinfo.locales'))->default('fr')->required(),
                TextInput::make('subject')->label('Objet de l\'e-mail')->maxLength(190)->required(fn ($get) => $get('channel') === 'email')->visible(fn ($get) => $get('channel') === 'email')->columnSpanFull(),
                Textarea::make('body')->label('Message')->required()->rows(8)->maxLength(fn ($get) => $get('channel') === 'sms' ? 300 : 10000)->columnSpanFull()
                    ->helperText('Paragraphes séparés par une ligne vide. Le lien de désinscription est ajouté automatiquement.'),
            ])->columns(3),
        ])->columns(1);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextEntry::make('name')->label('Campagne')->weight('bold'),
                TextEntry::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => Campaign::STATUSES[$state] ?? $state)->color(fn ($state) => self::STATUS_COLORS[$state] ?? 'gray'),
                TextEntry::make('channel')->label('Canal')->formatStateUsing(fn ($state) => $state === 'sms' ? 'SMS' : 'E-mail'),
                TextEntry::make('audience')->label('Destinataires')->formatStateUsing(fn ($state) => Campaign::AUDIENCES[$state] ?? $state),
                TextEntry::make('recipients_count')->label('Contacts consentants'),
                TextEntry::make('sent_count')->label('Envoyés'),
                TextEntry::make('skipped_count')->label('Non envoyés'),
                TextEntry::make('launched_at')->label('Lancée le')->dateTime('d/m/Y H:i', config('elecinfo.timezone'))->placeholder('—'),
                TextEntry::make('subject')->label('Objet')->placeholder('—')->columnSpanFull(),
                TextEntry::make('body')->label('Message')->columnSpanFull()->prose(),
            ])->columns(4),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Campagne')->searchable()->weight('bold'),
            TextColumn::make('channel')->label('Canal')->formatStateUsing(fn ($state) => $state === 'sms' ? 'SMS' : 'E-mail'),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => Campaign::STATUSES[$state] ?? $state)->color(fn ($state) => self::STATUS_COLORS[$state] ?? 'gray'),
            TextColumn::make('sent_count')->label('Envoyés')->formatStateUsing(fn ($state, Campaign $record) => $state.' / '.$record->recipients_count),
            TextColumn::make('launched_at')->label('Lancée le')->dateTime('d/m/Y H:i', config('elecinfo.timezone'))->placeholder('—'),
        ])->defaultSort('created_at', 'desc')->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function lifecycleActions(): array
    {
        $svc = fn () => app(CampaignService::class);

        return [
            EditAction::make(),
            Action::make('launch')->label('Lancer l\'envoi')->icon('heroicon-o-paper-airplane')->color('primary')
                ->visible(fn (Campaign $record) => $record->status === 'draft' && auth()->user()->can('campaigns.manage'))
                ->requiresConfirmation()
                ->modalDescription(fn (Campaign $record) => count($svc()->audience($record)).' contact(s) consentant(s) recevront ce message, par lots à chaque passage horaire. Cette action est définitive.')
                ->action(fn (Campaign $record) => InvoiceResource::run(fn () => $svc()->launch($record, auth()->user()), 'Campagne lancée : l\'envoi se fait par lots.')),
            Action::make('cancel')->label('Arrêter')->icon('heroicon-o-stop')->color('danger')
                ->visible(fn (Campaign $record) => in_array($record->status, ['draft', 'sending'], true) && auth()->user()->can('campaigns.manage'))
                ->requiresConfirmation()
                ->action(fn (Campaign $record) => InvoiceResource::run(fn () => $svc()->cancel($record, auth()->user()), 'Campagne arrêtée.')),
        ];
    }
}
