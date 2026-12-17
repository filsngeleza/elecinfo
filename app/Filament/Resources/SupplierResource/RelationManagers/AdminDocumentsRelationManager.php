<?php

namespace App\Filament\Resources\SupplierResource\RelationManagers;

use App\Filament\Resources\InvoiceResource;
use App\Models\SupplierDocument;
use App\Services\DocumentService;
use App\Services\SupplierService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Documents légaux du fournisseur avec échéance ; un document expiré est signalé. */
class AdminDocumentsRelationManager extends RelationManager
{
    protected static string $relationship = 'adminDocuments';

    protected static ?string $title = 'Documents administratifs';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()->can('stock.view');
    }

    public function isReadOnly(): bool
    {
        return ! auth()->user()->can('suppliers.manage');
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        $n = $ownerRecord->adminDocuments()->expired()->count();

        return $n ? $n.' expiré(s)' : null;
    }

    public static function getBadgeColor(Model $ownerRecord, string $pageClass): ?string
    {
        return 'danger';
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('reference')->label('Numéro')->maxLength(120),
            DatePicker::make('issued_on')->label('Délivré le')->native(false),
            DatePicker::make('expires_on')->label('Expire le')->native(false),
        ])->columns(3);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('type')->label('Document')->formatStateUsing(fn ($state) => SupplierDocument::TYPES[$state] ?? $state)->weight('bold'),
            TextColumn::make('reference')->label('Numéro')->placeholder('—'),
            TextColumn::make('issued_on')->label('Délivré le')->date('d/m/Y')->placeholder('—'),
            TextColumn::make('expires_on')->label('Expiration')->date('d/m/Y')->placeholder('Sans échéance')
                ->badge()->color(fn (SupplierDocument $record) => $record->isExpired() ? 'danger' : ($record->expires_on && $record->expires_on->lte(today()->addDays(SupplierService::DOCUMENT_ALERT_DAYS)) ? 'warning' : 'success'))
                ->description(fn (SupplierDocument $record) => $record->isExpired() ? 'Expiré' : null),
            TextColumn::make('document_id')->label('Fichier')->formatStateUsing(fn ($state) => $state ? 'Télécharger' : null)->placeholder('—')
                ->url(fn (SupplierDocument $record) => $record->document_id ? route('documents.download', ['document' => $record->document_id]) : null, true),
        ])->defaultSort('expires_on')
            ->headerActions([
                Action::make('add')->label('Ajouter un document')->icon('heroicon-o-plus')->visible(fn () => auth()->user()->can('suppliers.manage'))
                    ->schema([
                        Select::make('type')->label('Type')->options(SupplierDocument::TYPES)->required(),
                        TextInput::make('reference')->label('Numéro')->maxLength(120),
                        DatePicker::make('issued_on')->label('Délivré le')->native(false),
                        DatePicker::make('expires_on')->label('Expire le')->native(false),
                        FileUpload::make('file')->label('Fichier')->storeFiles(false)->required()->maxSize(DocumentService::MAX_KB)->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png']),
                    ])
                    ->action(fn (array $data) => InvoiceResource::run(fn () => app(SupplierService::class)->addDocument($this->getOwnerRecord(), $data, $data['file'], auth()->user()), 'Document enregistré.')),
            ])->recordActions([EditAction::make()]);
    }
}
