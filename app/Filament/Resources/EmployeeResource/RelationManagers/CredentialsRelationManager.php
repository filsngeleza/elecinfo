<?php

namespace App\Filament\Resources\EmployeeResource\RelationManagers;

use App\Models\EmployeeCertification;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Certifications et habilitations électriques, avec échéance (alerte 60 jours avant). */
class CredentialsRelationManager extends RelationManager
{
    protected static string $relationship = 'credentials';

    protected static ?string $title = 'Habilitations et certifications';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()->can('hr.view');
    }

    public function isReadOnly(): bool
    {
        return ! auth()->user()->can('hr.manage');
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        $n = $ownerRecord->credentials()->whereNotNull('expires_on')->whereDate('expires_on', '<', today(config('elecinfo.timezone'))->toDateString())->count();

        return $n ? $n.' expirée(s)' : null;
    }

    public static function getBadgeColor(Model $ownerRecord, string $pageClass): ?string
    {
        return 'danger';
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('kind')->label('Type')->options(['habilitation' => 'Habilitation électrique', 'certification' => 'Certification'])->required()->default('habilitation')->live(),
            Select::make('name')->label('Niveau')->options(EmployeeCertification::CLEARANCES)->required()->visible(fn ($get) => $get('kind') === 'habilitation'),
            TextInput::make('name')->label('Intitulé')->required()->maxLength(190)->visible(fn ($get) => $get('kind') !== 'habilitation'),
            TextInput::make('issuer')->label('Organisme')->maxLength(190),
            DatePicker::make('obtained_on')->label('Obtenue le')->native(false),
            DatePicker::make('expires_on')->label('Expire le')->native(false)->after('obtained_on'),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        $today = today(config('elecinfo.timezone'));

        return $table->columns([
            TextColumn::make('kind')->label('Type')->formatStateUsing(fn ($state) => $state === 'habilitation' ? 'Habilitation' : 'Certification')->badge()->color(fn ($state) => $state === 'habilitation' ? 'warning' : 'info'),
            TextColumn::make('name')->label('Intitulé')->formatStateUsing(fn ($state, EmployeeCertification $record) => $record->label())->weight('bold'),
            TextColumn::make('issuer')->label('Organisme')->placeholder('—'),
            TextColumn::make('obtained_on')->label('Obtenue le')->date('d/m/Y')->placeholder('—'),
            TextColumn::make('expires_on')->label('Expiration')->date('d/m/Y')->placeholder('Sans échéance')->badge()
                ->color(fn (EmployeeCertification $record) => ! $record->expires_on ? 'gray' : ($record->expires_on->lt($today) ? 'danger' : ($record->expires_on->lte($today->copy()->addDays(EmployeeCertification::ALERT_DAYS)) ? 'warning' : 'success')))
                ->description(fn (EmployeeCertification $record) => $record->expires_on?->lt($today) ? 'Expirée' : null),
        ])->defaultSort('expires_on')
            ->filters([SelectFilter::make('kind')->label('Type')->options(['habilitation' => 'Habilitation', 'certification' => 'Certification'])])
            ->headerActions([CreateAction::make()->label('Ajouter')])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
