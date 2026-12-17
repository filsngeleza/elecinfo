<?php

namespace App\Filament\Resources;

use App\Models\Expense;
use App\Models\Payment;
use App\Models\Project;
use App\Services\DocumentService;
use App\Services\ExpenseService;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Dépenses avec justificatif (M08). Une dépense sans justificatif est signalée. */
class ExpenseResource extends BaseResource
{
    protected static ?string $model = Expense::class;

    protected static ?string $viewPermission = 'finance.view';

    protected static ?string $managePermission = 'finance.expenses';

    protected static string|\UnitEnum|null $navigationGroup = 'Finance';

    protected static ?string $navigationLabel = 'Dépenses';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-receipt-percent';

    protected static ?string $modelLabel = 'dépense';

    protected static ?int $navigationSort = 3;

    public static function getNavigationBadge(): ?string
    {
        $n = Expense::query()->withoutReceipt()->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Dépenses sans justificatif';
    }

    /** Montant et rattachement ne changent plus après saisie (ils alimentent les coûts des projets). */
    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextInput::make('label')->label('Libellé')->required()->maxLength(190),
                Select::make('category')->label('Catégorie')->options(Expense::CATEGORIES)->required(),
                TextInput::make('supplier_name')->label('Fournisseur')->maxLength(190),
                DatePicker::make('spent_on')->label('Date')->native(false)->default(today(config('elecinfo.timezone')))->required(),
                Select::make('method')->label('Mode de paiement')->options(Payment::METHODS)->default('cash')->required(),
                Select::make('currency')->label('Devise')->options(['USD' => 'USD', 'CDF' => 'CDF'])->default('USD')->required(),
                TextInput::make('amount')->label('Montant TTC')->numeric()->minValue(0.01)->required(),
                Select::make('domain')->label('Domaine')->options(fn () => collect(config('elecinfo.domains'))->mapWithKeys(fn ($d, $k) => [$k => $d['fr']])),
                Select::make('project_id')->label('Projet')->searchable()
                    ->options(fn () => Project::query()->where('status', '!=', 'closed')->orderByDesc('id')->get()->mapWithKeys(fn ($p) => [$p->id => $p->code.' — '.$p->title]))
                    ->helperText('La dépense sera ajoutée aux coûts réels du projet.'),
                FileUpload::make('receipt')->label('Justificatif')->storeFiles(false)->maxSize(DocumentService::MAX_KB)
                    ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
                    ->helperText('PDF ou photo. Sans justificatif, la dépense reste signalée.'),
                Textarea::make('notes')->label('Note')->rows(2)->columnSpanFull(),
            ])->columns(2),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextEntry::make('label')->label('Libellé')->weight('bold'),
                TextEntry::make('category')->label('Catégorie')->formatStateUsing(fn ($state) => Expense::CATEGORIES[$state] ?? $state),
                TextEntry::make('amount')->label('Montant')->formatStateUsing(fn ($state, $record) => money($state, $record->currency, 'fr')),
                TextEntry::make('spent_on')->label('Date')->date('d/m/Y'),
                TextEntry::make('supplier_name')->label('Fournisseur')->placeholder('—'),
                TextEntry::make('method')->label('Mode')->formatStateUsing(fn ($state) => Payment::METHODS[$state] ?? $state),
                TextEntry::make('project.code')->label('Projet')->placeholder('—')->url(fn ($record) => $record->project_id ? ProjectResource::getUrl('view', ['record' => $record->project_id]) : null),
                TextEntry::make('document_id')->label('Justificatif')->badge()
                    ->state(fn (Expense $record) => $record->hasReceipt() ? 'Joint' : 'Manquant')
                    ->color(fn (Expense $record) => $record->hasReceipt() ? 'success' : 'warning')
                    ->url(fn (Expense $record) => $record->hasReceipt() ? route('documents.download', ['document' => $record->document_id]) : null, true),
                TextEntry::make('recorder.name')->label('Saisie par')->placeholder('—'),
                TextEntry::make('notes')->label('Note')->placeholder('—')->columnSpanFull(),
            ])->columns(4),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with('project'))->columns([
            TextColumn::make('spent_on')->label('Date')->date('d/m/Y')->sortable(),
            TextColumn::make('label')->label('Libellé')->searchable(['label', 'supplier_name'])->description(fn ($record) => $record->supplier_name),
            TextColumn::make('category')->label('Catégorie')->formatStateUsing(fn ($state) => Expense::CATEGORIES[$state] ?? $state),
            TextColumn::make('amount')->label('Montant')->formatStateUsing(fn ($state, $record) => money($state, $record->currency, 'fr'))->sortable(),
            TextColumn::make('project.code')->label('Projet')->placeholder('—'),
            IconColumn::make('document_id')->label('Justificatif')->state(fn (Expense $record) => $record->hasReceipt())->boolean()
                ->trueIcon('heroicon-o-paper-clip')->falseIcon('heroicon-o-exclamation-triangle')->falseColor('warning'),
        ])->defaultSort('spent_on', 'desc')
            ->filters([
                Filter::make('no_receipt')->label('Sans justificatif')->query(fn (Builder $query) => $query->whereNull('document_id')),
                SelectFilter::make('category')->label('Catégorie')->options(Expense::CATEGORIES),
                SelectFilter::make('currency')->label('Devise')->options(['USD' => 'USD', 'CDF' => 'CDF']),
                SelectFilter::make('project_id')->label('Projet')->relationship('project', 'code'),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function receiptAction(): Action
    {
        return Action::make('receipt')->label(fn (Expense $record) => $record->hasReceipt() ? 'Remplacer le justificatif' : 'Joindre le justificatif')
            ->icon('heroicon-o-paper-clip')->color(fn (Expense $record) => $record->hasReceipt() ? 'gray' : 'warning')
            ->visible(fn () => auth()->user()->can('finance.expenses'))
            ->schema([FileUpload::make('file')->label('Justificatif')->storeFiles(false)->required()->maxSize(DocumentService::MAX_KB)->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])])
            ->action(fn (Expense $record, array $data) => InvoiceResource::run(fn () => app(ExpenseService::class)->attachReceipt($record, $data['file'], auth()->user()), 'Justificatif enregistré.'));
    }
}
