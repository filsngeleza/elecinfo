<?php

namespace App\Filament\Resources;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Services\HrService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Congés et absences (M14). Chaque membre du personnel ayant un dossier demande ses congés ;
 * les RH voient toutes les demandes et les valident (jamais les leurs).
 */
class LeaveRequestResource extends BaseResource
{
    protected static ?string $model = LeaveRequest::class;

    protected static ?string $viewPermission = 'leave.request';

    protected static ?string $managePermission = 'leave.request';

    protected static string|\UnitEnum|null $navigationGroup = 'Ressources humaines';

    protected static ?string $navigationLabel = 'Congés et absences';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $modelLabel = 'demande d\'absence';

    protected static ?string $pluralModelLabel = 'congés et absences';

    protected static ?int $navigationSort = 2;

    public const STATUS_COLORS = ['requested' => 'warning', 'approved' => 'success', 'rejected' => 'danger', 'cancelled' => 'gray'];

    public static function seesAll(): bool
    {
        $u = auth()->user();

        return $u && ($u->can('hr.view') || $u->can('hr.leave_approve'));
    }

    public static function getEloquentQuery(): Builder
    {
        $q = parent::getEloquentQuery();

        return static::seesAll() ? $q : $q->whereHas('employee', fn ($w) => $w->where('user_id', auth()->id()));
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        if (! auth()->user()?->can('hr.leave_approve')) {
            return null;
        }
        $n = LeaveRequest::query()->where('status', 'requested')->count();

        return $n ? (string) $n : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                Select::make('employee_id')->label('Employé')->required()->searchable()
                    ->options(fn () => auth()->user()->can('hr.manage')
                        ? Employee::query()->where('active', true)->orderBy('name')->pluck('name', 'id')
                        : Employee::query()->where('user_id', auth()->id())->pluck('name', 'id'))
                    ->default(fn () => Employee::query()->where('user_id', auth()->id())->value('id'))
                    ->helperText('Sans dossier employé relié à votre compte, demandez aux RH de le créer.'),
                Select::make('type')->label('Type')->options(LeaveRequest::TYPES)->required()->default('annual'),
                DatePicker::make('starts_on')->label('Du')->required()->native(false),
                DatePicker::make('ends_on')->label('Au (inclus)')->required()->native(false)->afterOrEqual('starts_on'),
                TextInput::make('reason')->label('Motif (facultatif)')->maxLength(190)->columnSpanFull()
                    ->helperText('Ne précisez pas de raison médicale.'),
            ])->columns(2),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        $svc = fn () => app(HrService::class);

        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['employee', 'decider']))->columns([
            TextColumn::make('employee.name')->label('Employé')->searchable()->weight('bold'),
            TextColumn::make('type')->label('Type')->formatStateUsing(fn ($state) => LeaveRequest::TYPES[$state] ?? $state),
            TextColumn::make('starts_on')->label('Du')->date('d/m/Y')->sortable(),
            TextColumn::make('ends_on')->label('Au')->date('d/m/Y'),
            TextColumn::make('days')->label('Jours')->getStateUsing(fn (LeaveRequest $record) => $record->days()),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => LeaveRequest::STATUSES[$state] ?? $state)->color(fn ($state) => self::STATUS_COLORS[$state] ?? 'gray')
                ->description(fn (LeaveRequest $record) => $record->decision_note),
        ])->defaultSort('starts_on', 'desc')
            ->filters([SelectFilter::make('status')->label('Statut')->options(LeaveRequest::STATUSES)])
            ->recordActions([
                Action::make('approve')->label('Valider')->icon('heroicon-o-check')->color('success')
                    ->visible(fn (LeaveRequest $record) => $record->status === 'requested' && auth()->user()->can('hr.leave_approve') && (int) $record->employee->user_id !== (int) auth()->id())
                    ->requiresConfirmation()
                    ->action(function (LeaveRequest $record) use ($svc) {
                        $conflicts = InvoiceResource::run(fn () => $svc()->decideLeave($record, true, auth()->user()), 'Congé validé.');
                        if ($conflicts && $conflicts->isNotEmpty()) {
                            Notification::make()->title('Interventions à réaffecter : '.$conflicts->pluck('reference')->implode(', '))->warning()->persistent()->send();
                        }
                    }),
                Action::make('reject')->label('Refuser')->icon('heroicon-o-x-mark')->color('danger')
                    ->visible(fn (LeaveRequest $record) => $record->status === 'requested' && auth()->user()->can('hr.leave_approve') && (int) $record->employee->user_id !== (int) auth()->id())
                    ->schema([Textarea::make('note')->label('Motif du refus')->required()->rows(2)])
                    ->action(fn (LeaveRequest $record, array $data) => InvoiceResource::run(fn () => $svc()->decideLeave($record, false, auth()->user(), $data['note']), 'Demande refusée.')),
                Action::make('cancel')->label('Annuler')->icon('heroicon-o-arrow-uturn-left')->color('gray')
                    ->visible(fn (LeaveRequest $record) => ($record->status === 'requested' && (int) $record->employee->user_id === (int) auth()->id()) || (in_array($record->status, ['requested', 'approved'], true) && auth()->user()->can('hr.manage')))
                    ->requiresConfirmation()
                    ->action(fn (LeaveRequest $record) => InvoiceResource::run(fn () => $svc()->cancelLeave($record, auth()->user()), 'Demande annulée.')),
            ]);
    }
}
