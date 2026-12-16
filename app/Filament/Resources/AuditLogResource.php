<?php

namespace App\Filament\Resources;

use App\Models\AuditLog;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Journal d'audit : consultation seule, aucune modification ni suppression possible (ENF-SEC-09). */
class AuditLogResource extends BaseResource
{
    protected static ?string $model = AuditLog::class;

    protected static ?string $viewPermission = 'audit.view';

    protected static ?string $managePermission = null;

    protected static string|\UnitEnum|null $navigationGroup = 'Administration';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    protected static ?string $modelLabel = 'entrée du journal';

    protected static ?string $navigationLabel = 'Journal d\'audit';

    protected static ?int $navigationSort = 4;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('created_at')->label('Date')->dateTime('d/m/Y H:i:s', config('elecinfo.timezone'))->sortable(),
            TextColumn::make('user.name')->label('Utilisateur')->placeholder('Système / visiteur'),
            TextColumn::make('event')->label('Évènement')->badge()->searchable(),
            TextColumn::make('subject')->label('Objet')->state(fn ($record) => $record->subject_type ? class_basename($record->subject_type).' #'.$record->subject_id : '—'),
            TextColumn::make('changes')->label('Détails')->state(fn ($record) => $record->changes ? json_encode($record->changes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '—')->limit(80)->wrap(),
            TextColumn::make('ip')->label('IP')->toggleable(isToggledHiddenByDefault: true),
        ])->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('event')->label('Évènement')->options(fn () => AuditLog::query()->distinct()->orderBy('event')->pluck('event', 'event')->all()),
                SelectFilter::make('user_id')->label('Utilisateur')->relationship('user', 'name'),
            ]);
    }
}
