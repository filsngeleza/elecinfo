<?php

namespace App\Filament\Resources;

use App\Models\Incident;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Incidents remontés du terrain (portail technicien) : sécurité et matériel. */
class IncidentResource extends BaseResource
{
    protected static ?string $model = Incident::class;

    protected static ?string $viewPermission = 'tickets.view_all';

    protected static ?string $managePermission = 'tickets.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Interventions';

    protected static ?string $navigationLabel = 'Incidents';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-exclamation-triangle';

    protected static ?string $modelLabel = 'incident';

    protected static ?int $navigationSort = 5;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = Incident::query()->where('status', 'open')->count();

        return $n ? (string) $n : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('status')->label('Statut')->options(Incident::STATUSES)->required(),
            Select::make('severity')->label('Gravité')->options(Incident::SEVERITIES)->required(),
            Textarea::make('action_taken')->label('Mesures prises')->rows(4)->columnSpanFull(),
        ])->columns(2);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextEntry::make('reference')->label('Référence')->weight('bold'),
                TextEntry::make('type')->label('Type')->badge()->formatStateUsing(fn ($state) => Incident::TYPES[$state] ?? $state)->color(fn ($state) => $state === 'safety' ? 'danger' : 'warning'),
                TextEntry::make('severity')->label('Gravité')->formatStateUsing(fn ($state) => Incident::SEVERITIES[$state] ?? $state),
                TextEntry::make('status')->label('Statut')->formatStateUsing(fn ($state) => Incident::STATUSES[$state] ?? $state),
                TextEntry::make('reporter.name')->label('Signalé par')->placeholder('—'),
                TextEntry::make('occurred_at')->label('Survenu le')->dateTime('d/m/Y H:i', config('elecinfo.timezone')),
                TextEntry::make('ticket.reference')->label('Intervention')->placeholder('—')
                    ->url(fn ($record) => $record->ticket_id ? TicketResource::getUrl('view', ['record' => $record->ticket_id]) : null),
                TextEntry::make('description')->label('Description')->columnSpanFull(),
                TextEntry::make('action_taken')->label('Mesures prises')->placeholder('—')->columnSpanFull(),
            ])->columns(4),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('reference')->label('Réf.')->searchable(),
            TextColumn::make('type')->label('Type')->badge()->formatStateUsing(fn ($state) => Incident::TYPES[$state] ?? $state)->color(fn ($state) => $state === 'safety' ? 'danger' : 'warning'),
            TextColumn::make('severity')->label('Gravité')->formatStateUsing(fn ($state) => Incident::SEVERITIES[$state] ?? $state),
            TextColumn::make('description')->label('Description')->limit(60),
            TextColumn::make('reporter.name')->label('Signalé par'),
            TextColumn::make('occurred_at')->label('Date')->dateTime('d/m/Y H:i', config('elecinfo.timezone'))->sortable(),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => Incident::STATUSES[$state] ?? $state)
                ->color(fn ($state) => ['open' => 'danger', 'in_progress' => 'warning', 'closed' => 'success'][$state] ?? 'gray'),
        ])->defaultSort('occurred_at', 'desc')
            ->filters([SelectFilter::make('type')->label('Type')->options(Incident::TYPES), SelectFilter::make('status')->label('Statut')->options(Incident::STATUSES)])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }
}
