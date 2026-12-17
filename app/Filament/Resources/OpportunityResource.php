<?php

namespace App\Filament\Resources;

use App\Filament\Pages\Pipeline;
use App\Filament\Support\Fields;
use App\Models\Client;
use App\Models\Opportunity;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Opportunités commerciales (M02) : étapes, montant estimé, probabilité, échéance. */
class OpportunityResource extends BaseResource
{
    protected static ?string $model = Opportunity::class;

    protected static ?string $viewPermission = 'crm.view';

    protected static ?string $managePermission = 'crm.manage';

    protected static ?string $deletePermission = 'crm.delete';

    protected static string|\UnitEnum|null $navigationGroup = 'Ventes et clients';

    protected static ?string $navigationLabel = 'Opportunités';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-trending-up';

    protected static ?string $modelLabel = 'opportunité';

    protected static ?int $navigationSort = 3;

    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();

        return parent::getEloquentQuery()->with('client')
            ->when(! $user->can('crm.view_all'), fn (Builder $q) => $q->where(fn ($w) => $w->where('owner_id', $user->id)->orWhereHas('client', fn ($c) => $c->where('owner_id', $user->id))));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                Select::make('client_id')->label('Client')
                    ->options(fn () => Client::query()->visibleTo(auth()->user())->orderBy('name')->pluck('name', 'id'))
                    ->searchable()->required(),
                TextInput::make('title')->label('Intitulé')->required()->maxLength(190),
                Select::make('domain')->label('Domaine')->options(Fields::domainOptions()),
                Select::make('stage')->label('Étape')->options(Opportunity::STAGES)->default('new')->required()->live()
                    ->afterStateUpdated(fn ($state, Set $set) => $set('probability', Opportunity::STAGE_PROBABILITY[$state] ?? 10)),
                TextInput::make('amount')->label('Montant estimé')->numeric()->minValue(0),
                Select::make('currency')->label('Devise')->options(['USD' => 'USD', 'CDF' => 'CDF'])->default('USD'),
                TextInput::make('probability')->label('Probabilité (%)')->numeric()->minValue(0)->maxValue(100)->default(10),
                DatePicker::make('expected_close_on')->label('Signature espérée le')->native(false),
                Select::make('owner_id')->label('Commercial')
                    ->options(fn () => User::query()->where('is_staff', true)->where('is_active', true)->permission('crm.manage')->orderBy('name')->pluck('name', 'id'))
                    ->default(fn () => auth()->id())->disabled(fn () => ! auth()->user()->can('crm.assign'))->dehydrated(),
                TextInput::make('lost_reason')->label('Motif de perte')->visible(fn (Get $get) => $get('stage') === 'lost')->required(fn (Get $get) => $get('stage') === 'lost'),
            ])->columns(2),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->label('Opportunité')->searchable()->description(fn ($record) => $record->client?->name),
            TextColumn::make('domain')->label('Domaine')->formatStateUsing(fn ($state) => domain_label($state))->toggleable(),
            TextColumn::make('stage')->label('Étape')->badge()->formatStateUsing(fn ($state) => Opportunity::STAGES[$state] ?? $state)
                ->color(fn ($state) => ['won' => 'success', 'lost' => 'danger', 'negotiation' => 'warning'][$state] ?? 'info'),
            TextColumn::make('amount')->label('Montant')->formatStateUsing(fn ($state, $record) => $state ? money($state, $record->currency) : '—')->sortable(),
            TextColumn::make('probability')->label('Prob.')->suffix(' %'),
            TextColumn::make('expected_close_on')->label('Échéance')->date('d/m/Y')->sortable(),
            TextColumn::make('owner.name')->label('Commercial')->placeholder('—'),
        ])->defaultSort('updated_at', 'desc')
            ->filters([
                SelectFilter::make('stage')->label('Étape')->options(Opportunity::STAGES),
                SelectFilter::make('owner_id')->label('Commercial')->relationship('owner', 'name'),
            ])
            ->headerActions([
                Action::make('pipeline')->label('Vue en colonnes')->icon('heroicon-o-view-columns')->url(fn () => Pipeline::getUrl())->color('gray'),
            ])
            ->recordActions([EditAction::make()]);
    }
}
