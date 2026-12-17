<?php

namespace App\Filament\Resources;

use App\Filament\Support\Fields;
use App\Filament\Support\Tr;
use App\Models\JobOffer;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class JobOfferResource extends BaseResource
{
    protected static ?string $model = JobOffer::class;

    protected static ?string $viewPermission = 'cms.manage';

    protected static ?string $managePermission = 'cms.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Site web';


    protected static ?string $navigationLabel = 'Offres d\'emploi';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-briefcase';

    protected static ?string $modelLabel = 'offre d\'emploi';

    protected static ?string $pluralModelLabel = 'offres d\'emploi';

    protected static ?int $navigationSort = 7;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextInput::make('location')->label('Lieu')->default('Kinshasa'),
                TextInput::make('contract_type')->label('Contrat')->placeholder('CDI, CDD, stage…'),
                DatePicker::make('closes_on')->label('Date limite'),
                Tr::tabs(fn (string $l, bool $def) => [...Fields::titleSlug($l, $def), RichEditor::make("body.$l")->label('Description du poste')->required($def)]),
            ])->columns(3),
            Fields::publishing(),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->label('Poste')->getStateUsing(fn ($record) => $record->tr('title', 'fr')),
            TextColumn::make('closes_on')->label('Date limite')->date('d/m/Y'),
            Fields::statusColumn(),
        ])->recordActions([EditAction::make()]);
    }
}
