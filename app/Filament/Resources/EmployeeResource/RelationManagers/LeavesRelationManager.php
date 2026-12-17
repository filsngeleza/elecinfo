<?php

namespace App\Filament\Resources\EmployeeResource\RelationManagers;

use App\Filament\Resources\LeaveRequestResource;
use App\Models\LeaveRequest;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Historique des absences (les demandes se traitent dans « Congés et absences »). */
class LeavesRelationManager extends RelationManager
{
    protected static string $relationship = 'leaves';

    protected static ?string $title = 'Congés et absences';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()->can('hr.view');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('type')->label('Type')->formatStateUsing(fn ($state) => LeaveRequest::TYPES[$state] ?? $state),
            TextColumn::make('starts_on')->label('Du')->date('d/m/Y')->sortable(),
            TextColumn::make('ends_on')->label('Au')->date('d/m/Y'),
            TextColumn::make('days')->label('Jours')->getStateUsing(fn (LeaveRequest $record) => $record->days()),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => LeaveRequest::STATUSES[$state] ?? $state)
                ->color(fn ($state) => LeaveRequestResource::STATUS_COLORS[$state] ?? 'gray'),
        ])->defaultSort('starts_on', 'desc');
    }
}
