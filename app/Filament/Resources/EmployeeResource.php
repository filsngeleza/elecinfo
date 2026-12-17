<?php

namespace App\Filament\Resources;

use App\Filament\Resources\EmployeeResource\RelationManagers;
use App\Filament\Support\Fields;
use App\Models\Employee;
use App\Models\User;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Dossiers employés (M14) : accès limité aux RH et à la direction (permission hr.view). */
class EmployeeResource extends BaseResource
{
    protected static ?string $model = Employee::class;

    protected static ?string $viewPermission = 'hr.view';

    protected static ?string $managePermission = 'hr.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Ressources humaines';

    protected static ?string $navigationLabel = 'Employés';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-identification';

    protected static ?string $modelLabel = 'employé';

    protected static ?int $navigationSort = 1;

    public static function canDelete(Model $record): bool
    {
        return false; // un départ se renseigne par la date de sortie : l'historique reste
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Identité et poste')->description('Données strictement nécessaires : pas de salaire, de pièce d\'identité ni de donnée de santé.')->schema([
                TextInput::make('name')->label('Nom complet')->required()->maxLength(190),
                TextInput::make('job_title')->label('Poste')->maxLength(190),
                TextInput::make('department')->label('Service')->maxLength(60)->datalist(['Direction', 'Technique', 'Commercial', 'Finance', 'Logistique', 'Administration']),
                Select::make('contract_type')->label('Contrat')->options(Employee::CONTRACTS),
                DatePicker::make('hired_on')->label('Entrée le')->native(false),
                DatePicker::make('left_on')->label('Sortie le')->native(false)->after('hired_on'),
                Toggle::make('active')->label('Actif')->default(true),
            ])->columns(3),
            Section::make('Contact')->schema([
                TextInput::make('email')->label('E-mail professionnel')->email()->maxLength(190),
                TextInput::make('phone')->label('Téléphone')->tel()->maxLength(40),
                TextInput::make('emergency_contact')->label('Contact d\'urgence (nom et téléphone)')->maxLength(190),
                Select::make('user_id')->label('Compte d\'accès')->searchable()->unique(ignoreRecord: true)
                    ->options(fn () => User::query()->where('is_staff', true)->orderBy('name')->pluck('name', 'id'))
                    ->helperText('Relie le dossier au compte du back-office : planning, affectations, pointages.'),
            ])->columns(2),
            Section::make('Spécialités')->description('Utilisées pour proposer les techniciens à l\'affectation des interventions.')->schema([
                CheckboxList::make('specialties')->hiddenLabel()->options(Fields::domainOptions(false))->columns(4),
            ]),
            Section::make()->schema([Textarea::make('notes')->label('Notes RH')->rows(3)]),
        ])->columns(1);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextEntry::make('number')->label('Matricule')->weight('bold'),
                TextEntry::make('name')->label('Nom'),
                TextEntry::make('job_title')->label('Poste')->placeholder('—'),
                TextEntry::make('department')->label('Service')->placeholder('—'),
                TextEntry::make('contract_type')->label('Contrat')->formatStateUsing(fn ($state) => Employee::CONTRACTS[$state] ?? $state)->placeholder('—'),
                TextEntry::make('hired_on')->label('Entrée le')->date('d/m/Y')->placeholder('—'),
                TextEntry::make('left_on')->label('Sortie le')->date('d/m/Y')->placeholder('—'),
                TextEntry::make('user.name')->label('Compte d\'accès')->placeholder('Aucun'),
                TextEntry::make('email')->label('E-mail')->placeholder('—'),
                TextEntry::make('phone')->label('Téléphone')->placeholder('—'),
                TextEntry::make('emergency_contact')->label('Contact d\'urgence')->placeholder('—'),
                TextEntry::make('specialties')->label('Spécialités')->badge()->placeholder('—')
                    ->formatStateUsing(fn ($state) => Fields::domainOptions()[$state] ?? $state),
                TextEntry::make('teams.name')->label('Équipes')->badge()->placeholder('—'),
                TextEntry::make('notes')->label('Notes RH')->placeholder('—')->columnSpanFull(),
            ])->columns(4),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('number')->label('Matricule')->searchable(),
            TextColumn::make('name')->label('Nom')->searchable()->weight('bold'),
            TextColumn::make('job_title')->label('Poste')->placeholder('—'),
            TextColumn::make('department')->label('Service')->placeholder('—'),
            TextColumn::make('specialties')->label('Spécialités')->badge()->formatStateUsing(fn ($state) => Fields::domainOptions()[$state] ?? $state)->placeholder('—'),
            IconColumn::make('active')->label('Actif')->boolean(),
        ])->defaultSort('name')
            ->filters([
                TernaryFilter::make('active')->label('Actif')->default(true),
                SelectFilter::make('department')->label('Service')->options(fn () => Employee::query()->whereNotNull('department')->distinct()->orderBy('department')->pluck('department', 'department')),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\CredentialsRelationManager::class,
            RelationManagers\SkillsRelationManager::class,
            RelationManagers\TrainingsRelationManager::class,
            RelationManagers\LeavesRelationManager::class,
            RelationManagers\WorkLogsRelationManager::class,
        ];
    }

    public static function lifecycleActions(): array
    {
        return [EditAction::make()];
    }
}
