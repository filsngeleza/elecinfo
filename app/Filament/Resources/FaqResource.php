<?php

namespace App\Filament\Resources;

use App\Filament\Support\Tr;
use App\Models\Faq;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class FaqResource extends BaseResource
{
    protected static ?string $model = Faq::class;

    protected static ?string $viewPermission = 'cms.manage';

    protected static ?string $managePermission = 'cms.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Site web';


    protected static ?string $navigationLabel = 'FAQ';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-question-mark-circle';

    protected static ?string $modelLabel = 'question (FAQ)';

    protected static ?string $pluralModelLabel = 'FAQ';

    protected static ?int $navigationSort = 6;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('topic')->label('Thème')->options(['general' => 'Généralités', 'devis' => 'Devis et visites', 'solaire' => 'Énergie solaire', 'intervention' => 'Interventions et maintenance'])->required()->default('general'),
            TextInput::make('position')->label('Ordre')->numeric()->default(0),
            Toggle::make('is_visible')->label('Visible')->default(true),
            Tr::tabs(fn (string $l, bool $def) => [
                TextInput::make("question.$l")->label('Question')->required($def),
                Textarea::make("answer.$l")->label('Réponse')->required($def)->rows(4),
            ]),
        ])->columns(3);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('question')->label('Question')->getStateUsing(fn ($record) => $record->tr('question', 'fr'))->wrap(),
            TextColumn::make('topic')->label('Thème')->badge(),
            IconColumn::make('is_visible')->label('Visible')->boolean(),
        ])->reorderable('position')->defaultSort('position')->recordActions([EditAction::make()]);
    }
}
