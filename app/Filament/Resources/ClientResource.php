<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ClientResource\RelationManagers;
use App\Filament\Support\Fields;
use App\Models\Client;
use App\Models\User;
use App\Support\QuoteForm;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/** CRM (M02) : prospects et clients, contacts, sites, historique des échanges. */
class ClientResource extends BaseResource
{
    protected static ?string $model = Client::class;

    protected static ?string $viewPermission = 'crm.view';

    protected static ?string $managePermission = 'crm.manage';

    protected static ?string $deletePermission = 'crm.delete';

    protected static string|\UnitEnum|null $navigationGroup = 'Ventes et clients';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static ?string $modelLabel = 'client';

    protected static ?string $navigationLabel = 'Clients et prospects';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 2;

    /** Un commercial ne voit que ses dossiers (crm.view_all pour tout voir). */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class])->visibleTo(auth()->user());
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'email', 'phone'];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Identité')->schema([
                Select::make('type')->label('Type')->options(Client::TYPES)->default('individual')->required()->live(),
                Select::make('status')->label('Statut')->options(Client::STATUSES)->default('prospect')->required(),
                TextInput::make('name')->label('Nom')->required()->maxLength(160),
                TextInput::make('legal_name')->label('Raison sociale')->visible(fn (Get $get) => $get('type') === 'company'),
                TextInput::make('rccm')->label('RCCM')->visible(fn (Get $get) => $get('type') === 'company'),
                TextInput::make('id_nat')->label('Id. nat.')->visible(fn (Get $get) => $get('type') === 'company'),
                TextInput::make('nif')->label('NIF')->visible(fn (Get $get) => $get('type') === 'company'),
                TextInput::make('segment')->label('Segment')->placeholder('Hôtel, école, hôpital, ONG…')->maxLength(40),
            ])->columns(2),
            Section::make('Coordonnées')->schema([
                TextInput::make('email')->label('E-mail')->email(),
                TextInput::make('phone')->label('Téléphone')->tel(),
                TextInput::make('whatsapp')->label('WhatsApp')->tel(),
                TextInput::make('address')->label('Adresse'),
                Select::make('commune')->label('Commune')->options(array_combine(QuoteForm::COMMUNES, QuoteForm::COMMUNES))->searchable(),
                TextInput::make('city')->label('Ville')->default('Kinshasa'),
                Select::make('locale')->label('Langue')->options(config('elecinfo.locales'))->default('fr'),
            ])->columns(3),
            Section::make('Suivi commercial')->schema([
                Select::make('source')->label('Origine')->options(Client::SOURCES)->default('phone'),
                Select::make('owner_id')->label('Commercial responsable')
                    ->options(fn () => User::query()->where('is_staff', true)->where('is_active', true)->permission('crm.manage')->orderBy('name')->pluck('name', 'id'))
                    ->default(fn () => auth()->id())
                    ->disabled(fn () => ! auth()->user()->can('crm.assign'))->dehydrated(),
                CheckboxList::make('domains')->label('Domaines d\'intérêt')->options(Fields::domainOptions())->columns(4)->columnSpanFull(),
                Textarea::make('notes')->label('Notes internes')->rows(3)->columnSpanFull(),
                Toggle::make('marketing_consent')->label('Accepte de recevoir nos informations commerciales')->helperText('Consentement explicite requis.'),
                Toggle::make('whatsapp_opt_in_at')->label('Accepte les notifications WhatsApp')
                    ->formatStateUsing(fn ($state) => (bool) $state)
                    ->dehydrateStateUsing(fn ($state, ?Client $record) => $state ? ($record?->whatsapp_opt_in_at ?? now()) : null)
                    ->helperText('Accord explicite du client (opt-in) exigé par WhatsApp. Notez d\'où vient l\'accord.'),
                TextInput::make('whatsapp_opt_in_source')->label('Origine de l\'accord WhatsApp')->maxLength(40)->placeholder('Appel, formulaire signé, message WhatsApp…'),
                Toggle::make('requires_order_approval')->label('Commandes boutique validées en interne')
                    ->helperText('Compte entreprise : une commande passée par un acheteur attend la validation d\'un responsable habilité avant la facture.'),
            ])->columns(2),
        ])->columns(1);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextEntry::make('name')->label('Nom'),
                TextEntry::make('type')->label('Type')->formatStateUsing(fn ($state) => Client::TYPES[$state] ?? $state),
                TextEntry::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => Client::STATUSES[$state] ?? $state),
                TextEntry::make('email')->label('E-mail')->copyable()->placeholder('—'),
                TextEntry::make('phone')->label('Téléphone')->copyable()->placeholder('—'),
                TextEntry::make('whatsapp')->label('WhatsApp')->placeholder('—'),
                TextEntry::make('address')->label('Adresse')->state(fn ($record) => collect([$record->address, $record->commune, $record->city])->filter()->implode(', '))->placeholder('—'),
                TextEntry::make('source')->label('Origine')->formatStateUsing(fn ($state) => Client::SOURCES[$state] ?? $state),
                TextEntry::make('owner.name')->label('Commercial')->placeholder('Non affecté'),
                TextEntry::make('domains')->label('Domaines')->state(fn ($record) => collect($record->domains ?? [])->map(fn ($d) => domain_label($d))->implode(', '))->placeholder('—'),
                TextEntry::make('notes')->label('Notes')->columnSpanFull()->placeholder('—'),
            ])->columns(3),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Nom')->searchable(query: fn (Builder $q, string $search) => $q->search($search))->sortable()
                ->description(fn ($record) => $record->type === 'company' ? 'Entreprise' : null),
            TextColumn::make('phone')->label('Téléphone'),
            TextColumn::make('email')->label('E-mail')->toggleable(),
            TextColumn::make('commune')->label('Commune')->toggleable(),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => Client::STATUSES[$state] ?? $state)
                ->color(fn ($state) => ['prospect' => 'warning', 'client' => 'success'][$state] ?? 'gray'),
            TextColumn::make('source')->label('Origine')->formatStateUsing(fn ($state) => Client::SOURCES[$state] ?? $state)->toggleable(),
            TextColumn::make('owner.name')->label('Commercial')->placeholder('—'),
            TextColumn::make('created_at')->label('Créé le')->date('d/m/Y')->sortable(),
        ])->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')->label('Statut')->options(Client::STATUSES),
                SelectFilter::make('source')->label('Origine')->options(Client::SOURCES),
                SelectFilter::make('owner_id')->label('Commercial')->relationship('owner', 'name'),
                TrashedFilter::make(),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\InteractionsRelationManager::class,
            RelationManagers\ContactsRelationManager::class,
            RelationManagers\SitesRelationManager::class,
            RelationManagers\QuoteRequestsRelationManager::class,
            RelationManagers\QuotesRelationManager::class,
            RelationManagers\TicketsRelationManager::class,
        ];
    }
}
