<?php

namespace App\Filament\Resources;

use App\Filament\Support\Fields;
use App\Filament\Support\Tr;
use App\Models\Partner;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Partenaires réels : affichage public seulement avec une autorisation datée (règle M01). */
class PartnerResource extends BaseResource
{
    protected static ?string $model = Partner::class;

    protected static ?string $viewPermission = 'cms.manage';

    protected static ?string $managePermission = 'cms.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Site web';


    protected static ?string $navigationLabel = 'Partenaires';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?string $modelLabel = 'partenaire';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextInput::make('name')->label('Nom')->required()->maxLength(160),
                Select::make('kind')->label('Type')->options(['partner' => 'Partenaire', 'supplier' => 'Fournisseur', 'brand' => 'Marque distribuée'])->default('partner'),
                TextInput::make('url')->label('Site web')->url()->maxLength(255),
                Fields::image('logo_id', 'Logo'),
                Tr::tabs(fn (string $l) => [Textarea::make("description.$l")->label('Description')->rows(2)]),
            ])->columns(2),
            Section::make('Autorisation d\'affichage')->schema([
                DatePicker::make('display_authorized_at')->label('Autorisation reçue le'),
                TextInput::make('authorization_reference')->label('Référence de l\'autorisation')->helperText('E-mail, courrier, contrat…'),
                Toggle::make('is_visible')->label('Afficher sur le site'),
                TextInput::make('position')->label('Ordre')->numeric()->default(0),
            ])->columns(2),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Nom')->searchable(),
            TextColumn::make('kind')->label('Type'),
            TextColumn::make('display_authorized_at')->label('Autorisation')->date('d/m/Y')->placeholder('Aucune'),
            IconColumn::make('is_visible')->label('Visible')->boolean(),
        ])->recordActions([EditAction::make()]);
    }
}
