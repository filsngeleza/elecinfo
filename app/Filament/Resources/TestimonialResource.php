<?php

namespace App\Filament\Resources;

use App\Filament\Support\Tr;
use App\Models\Testimonial;
use App\Services\Audit;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Témoignages réels, liés à un client du CRM, publiés après validation par un responsable (règle M01). */
class TestimonialResource extends BaseResource
{
    protected static ?string $model = Testimonial::class;

    protected static ?string $viewPermission = 'cms.manage';

    protected static ?string $managePermission = 'cms.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Site web';


    protected static ?string $navigationLabel = 'Témoignages';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-bottom-center-text';

    protected static ?string $modelLabel = 'témoignage';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                Select::make('client_id')->label('Client (CRM)')->relationship('client', 'name')->searchable()->preload()->required()->helperText('Un témoignage doit provenir d\'un client réel enregistré.'),
                TextInput::make('author_name')->label('Nom affiché')->required(),
                TextInput::make('author_role')->label('Fonction / entreprise'),
                Select::make('rating')->label('Note')->options([5 => '5', 4 => '4', 3 => '3', 2 => '2', 1 => '1']),
                Tr::tabs(fn (string $l, bool $def) => [Textarea::make("quote.$l")->label('Témoignage')->required($def)->rows(4)->maxLength(600)]),
                Toggle::make('is_visible')->label('Afficher sur le site')->helperText('Effectif uniquement après validation.'),
            ])->columns(2),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('author_name')->label('Auteur'),
            TextColumn::make('client.name')->label('Client'),
            TextColumn::make('approved_at')->label('Validé le')->dateTime('d/m/Y')->placeholder('À valider'),
            IconColumn::make('is_visible')->label('Visible')->boolean(),
        ])->recordActions([
            Action::make('approve')->label('Valider')->icon('heroicon-o-check-badge')->color('success')
                ->visible(fn ($record) => ! $record->approved_at && auth()->user()->can('testimonials.approve'))
                ->requiresConfirmation()->modalDescription('Confirmez que ce témoignage est authentique et que le client a autorisé sa publication.')
                ->action(function ($record) {
                    $record->update(['approved_at' => now(), 'approved_by' => auth()->id()]);
                    Audit::log('testimonial.approved', $record);
                }),
            EditAction::make(),
        ]);
    }
}
