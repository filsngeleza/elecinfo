<?php

namespace App\Filament\Resources;

use App\Models\Client;
use App\Models\CrmTask;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Relances et tâches commerciales (rappeler, envoyer une documentation, visiter un site). */
class CrmTaskResource extends BaseResource
{
    protected static ?string $model = CrmTask::class;

    protected static ?string $viewPermission = 'crm.view';

    protected static ?string $managePermission = 'crm.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Ventes et clients';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-bell-alert';

    protected static ?string $modelLabel = 'relance';

    protected static ?string $navigationLabel = 'Relances';

    protected static ?int $navigationSort = 6;

    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();

        return parent::getEloquentQuery()->with(['client', 'assignee'])
            ->when(! $user->can('crm.view_all'), fn (Builder $q) => $q->where('assigned_to', $user->id));
    }

    public static function getNavigationBadge(): ?string
    {
        $n = static::getEloquentQuery()->whereNull('done_at')->where('due_at', '<=', now())->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextInput::make('title')->label('À faire')->required()->maxLength(190)->columnSpanFull(),
                Select::make('client_id')->label('Client')->options(fn () => Client::query()->visibleTo(auth()->user())->orderBy('name')->pluck('name', 'id'))->searchable(),
                DateTimePicker::make('due_at')->label('Échéance')->seconds(false)->timezone(config('elecinfo.timezone'))->native(false)->required(),
                Select::make('assigned_to')->label('Responsable')
                    ->options(fn () => User::query()->where('is_staff', true)->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                    ->default(fn () => auth()->id())->disabled(fn () => ! auth()->user()->can('crm.assign'))->dehydrated(),
            ])->columns(2),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->label('À faire')->wrap(),
            TextColumn::make('client.name')->label('Client')->placeholder('—'),
            TextColumn::make('due_at')->label('Échéance')->dateTime('d/m/Y H:i', config('elecinfo.timezone'))->sortable()
                ->color(fn ($record) => ! $record->done_at && $record->due_at?->isPast() ? 'danger' : null),
            TextColumn::make('assignee.name')->label('Responsable'),
            TextColumn::make('done_at')->label('Faite le')->dateTime('d/m/Y', config('elecinfo.timezone'))->placeholder('À faire'),
        ])->defaultSort('due_at')
            ->filters([TernaryFilter::make('done')->label('Faites')->nullable()->attribute('done_at')->default(false)])
            ->recordActions([
                Action::make('done')->label('Fait')->icon('heroicon-o-check')->color('success')
                    ->visible(fn ($record) => ! $record->done_at)->action(fn ($record) => $record->update(['done_at' => now()])),
                EditAction::make(),
            ]);
    }
}
