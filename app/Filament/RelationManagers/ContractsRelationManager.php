<?php

namespace App\Filament\RelationManagers;

use App\Filament\Resources\InvoiceResource;
use App\Models\ThirdPartyContract;
use App\Services\DocumentService;
use App\Services\SupplierService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Contrats d'un fournisseur ou d'un partenaire (M15) ; l'échéance (préavis compris) déclenche une alerte. */
class ContractsRelationManager extends RelationManager
{
    protected static string $relationship = 'contracts';

    protected static ?string $title = 'Contrats';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()->can('suppliers.manage') || auth()->user()->can('documents.contracts');
    }

    public function isReadOnly(): bool
    {
        return ! auth()->user()->can('suppliers.manage');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('Objet')->required()->maxLength(190),
            TextInput::make('reference')->label('Référence')->maxLength(80),
            DatePicker::make('starts_on')->label('Début')->native(false)->required(),
            DatePicker::make('ends_on')->label('Fin')->native(false)->afterOrEqual('starts_on'),
            TextInput::make('notice_days')->label('Préavis (jours)')->integer()->minValue(0)->default(0),
            TextInput::make('alert_days')->label('Alerte (jours avant la date de décision)')->integer()->minValue(0)->default(30),
            Toggle::make('auto_renew')->label('Reconduction tacite'),
            Textarea::make('notes')->label('Notes')->rows(2)->columnSpanFull(),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->label('Objet')->weight('bold')->description(fn ($record) => $record->reference),
            TextColumn::make('starts_on')->label('Début')->date('d/m/Y'),
            TextColumn::make('ends_on')->label('Fin')->date('d/m/Y')->placeholder('Indéterminée'),
            TextColumn::make('decision')->label('Décision avant le')->state(fn (ThirdPartyContract $record) => $record->decisionDate()?->format('d/m/Y'))->placeholder('—'),
            TextColumn::make('status')->label('État')->badge()->state(fn (ThirdPartyContract $record) => $record->status())
                ->color(fn ($state) => ['Échu' => 'danger', 'Échéance proche' => 'warning', 'En cours' => 'success'][$state] ?? 'gray'),
            TextColumn::make('document_id')->label('Contrat signé')->formatStateUsing(fn ($state) => $state ? 'Télécharger' : null)->placeholder('Non joint')
                ->url(fn (ThirdPartyContract $record) => $record->document_id ? route('documents.download', ['document' => $record->document_id]) : null, true),
        ])->headerActions([CreateAction::make()->label('Ajouter un contrat')])
            ->recordActions([
                Action::make('file')->label('Joindre le contrat')->icon('heroicon-o-paper-clip')->color('gray')
                    ->visible(fn () => auth()->user()->can('suppliers.manage'))
                    ->schema([FileUpload::make('file')->label('Contrat signé (PDF)')->storeFiles(false)->required()->maxSize(DocumentService::MAX_KB)->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])])
                    ->action(fn (ThirdPartyContract $record, array $data) => InvoiceResource::run(fn () => app(SupplierService::class)->attachContractFile($record, $data['file'], auth()->user()), 'Contrat enregistré dans la GED.')),
                EditAction::make(), DeleteAction::make(),
            ]);
    }
}
