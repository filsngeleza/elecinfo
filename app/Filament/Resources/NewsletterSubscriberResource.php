<?php

namespace App\Filament\Resources;

use App\Models\NewsletterSubscriber;
use App\Services\Audit;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Abonnés à la lettre d'information (double confirmation). Export CSV des seuls abonnés confirmés et actifs. */
class NewsletterSubscriberResource extends BaseResource
{
    protected static ?string $model = NewsletterSubscriber::class;

    protected static ?string $viewPermission = 'newsletter.view';

    protected static ?string $managePermission = null;

    protected static string|\UnitEnum|null $navigationGroup = 'Contenus du site';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-envelope-open';

    protected static ?string $modelLabel = 'abonné';

    protected static ?string $navigationLabel = 'Lettre d\'information';

    protected static ?int $navigationSort = 30;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $tz = config('elecinfo.timezone');

        return $table->columns([
            TextColumn::make('email')->label('E-mail')->searchable(),
            TextColumn::make('locale')->label('Langue')->formatStateUsing(fn ($state) => strtoupper($state)),
            TextColumn::make('consented_at')->label('Consentement')->dateTime('d/m/Y H:i', $tz),
            TextColumn::make('confirmed_at')->label('Confirmé le')->dateTime('d/m/Y', $tz)->placeholder('En attente'),
            TextColumn::make('unsubscribed_at')->label('Désinscrit le')->dateTime('d/m/Y', $tz)->placeholder('—'),
        ])->defaultSort('created_at', 'desc')
            ->filters([
                TernaryFilter::make('active')->label('Actifs')->queries(
                    true: fn (Builder $q) => $q->whereNotNull('confirmed_at')->whereNull('unsubscribed_at'),
                    false: fn (Builder $q) => $q->where(fn ($w) => $w->whereNull('confirmed_at')->orWhereNotNull('unsubscribed_at')),
                ),
            ])
            ->headerActions([
                Action::make('export')->label('Exporter les abonnés actifs (CSV)')->icon('heroicon-o-arrow-down-tray')->color('gray')
                    ->action(function () {
                        Audit::log('newsletter.export');
                        $rows = NewsletterSubscriber::query()->whereNotNull('confirmed_at')->whereNull('unsubscribed_at')->orderBy('email')->get(['email', 'locale', 'confirmed_at']);

                        return response()->streamDownload(function () use ($rows) {
                            $out = fopen('php://output', 'w');
                            fputcsv($out, ['email', 'langue', 'confirme_le']);
                            foreach ($rows as $r) {
                                fputcsv($out, [$r->email, $r->locale, $r->confirmed_at?->toIso8601String()]);
                            }
                            fclose($out);
                        }, 'abonnes-elecinfo-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
                    }),
            ]);
    }
}
