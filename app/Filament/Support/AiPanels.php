<?php

namespace App\Filament\Support;

use App\Ai\Assist;
use App\Ai\RequestClassifier;
use App\Models\AiSuggestion;
use App\Models\Quote;
use App\Models\Ticket;
use App\Services\Audit;
use App\Services\QuoteService;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

/** Éléments d'interface de l'aide automatique (M19) partagés par les fiches intervention, demande et devis. */
class AiPanels
{
    /** Qualification suggérée et son statut de validation. */
    public static function suggestionsEntry(): TextEntry
    {
        return TextEntry::make('ai_qualification')->label('Qualification suggérée')->columnSpanFull()
            ->state(function (Model $record) {
                $rows = $record->aiSuggestions()->get();
                if ($rows->isEmpty()) {
                    return null;
                }

                return new HtmlString($rows->map(fn (AiSuggestion $s) => e(AiSuggestion::FIELDS[$s->field] ?? $s->field).' : <strong>'.e($s->label($s->suggested)).'</strong>'
                    .($s->suggested ? ' (confiance '.(int) round($s->confidence * 100).' %'.($s->matched ? ', mots : '.e(implode(', ', $s->matched)) : '').')' : ' (aucun indice)')
                    .' · '.e(AiSuggestion::STATUSES[$s->status]).($s->status === 'corrected' ? ' en '.e($s->label($s->final)) : ''))->implode('<br>'));
            })->placeholder('Aucune suggestion')
            ->helperText('Suggestion par mots-clés, sans service externe. Vérifiez puis cliquez sur « Valider la qualification ».');
    }

    public static function reviewAction(string $permission): Action
    {
        return Action::make('reviewQualification')->label('Valider la qualification')->icon('heroicon-o-check-badge')->color('gray')
            ->visible(fn (Model $record) => auth()->user()->can($permission) && $record->aiSuggestions()->where('status', 'pending')->exists())
            ->requiresConfirmation()
            ->modalDescription('Les valeurs actuelles de la fiche (domaine, priorité, type) sont retenues. Corrigez la fiche avant de valider si la suggestion est fausse.')
            ->action(function (Model $record) {
                $n = app(RequestClassifier::class)->review($record, auth()->user());
                Audit::log('ai.qualification_reviewed', $record, ['fields' => $n]);
                Notification::make()->title('Qualification validée.')->success()->send();
            });
    }

    /** Section « Aide automatique » de la fiche intervention. */
    public static function ticketSection(): Section
    {
        return Section::make('Aide automatique')->description('Propositions calculées à partir de l\'historique de l\'entreprise. À vérifier avant toute décision.')
            ->collapsible()->collapsed()->schema([
                self::suggestionsEntry(),
                TextEntry::make('ai_diagnostic')->label('Pistes de diagnostic (interventions similaires déjà résolues)')->columnSpanFull()
                    ->state(function (Ticket $record) {
                        $list = app(Assist::class)->similarTickets($record);
                        if (! $list) {
                            return null;
                        }

                        return new HtmlString('<p style="color:#b45309;font-weight:600">À valider par un technicien qualifié et habilité. Ne jamais intervenir sous tension sans habilitation.</p>'
                            .collect($list)->map(fn ($s) => '<p><strong>'.e($s['reference']).'</strong> · '.e($s['title']).'<br>'.e($s['resolution']).'</p>')->implode(''));
                    })->placeholder('Aucune intervention similaire dans l\'historique.'),
                TextEntry::make('ai_summary')->label('Synthèse du rapport (générée automatiquement)')->columnSpanFull()
                    ->state(fn (Ticket $record) => ($s = app(Assist::class)->ticketSummary($record)) ? new HtmlString(nl2br(e($s)).'<br><em style="opacity:.7">Générée automatiquement à partir du rapport saisi.</em>') : null)
                    ->placeholder('Disponible quand les travaux réalisés ou le rapport du technicien sont saisis.'),
            ]);
    }

    /** Suggestions de lignes pour un devis en brouillon : le commercial coche celles à ajouter. */
    public static function quoteLinesAction(): Action
    {
        return Action::make('suggestLines')->label('Suggestions de lignes')->icon('heroicon-o-light-bulb')->color('gray')
            ->visible(fn (Quote $record) => $record->status === 'draft' && auth()->user()->can('quotes.manage'))
            ->modalDescription(function (Quote $record) {
                $s = app(Assist::class)->quoteLineSuggestions($record);

                return $s['enough']
                    ? 'Articles les plus fréquents dans les '.$s['history'].' devis acceptés du même domaine. Cochez ceux à ajouter ; vérifiez quantités et prix avant envoi.'
                    : 'Historique insuffisant : il faut au moins '.config('ai.quote_suggestions.min_quotes').' devis acceptés dans le domaine de ce devis (actuellement '.$s['history'].').';
            })
            ->schema(fn (Quote $record) => [CheckboxList::make('items')->label('Articles suggérés')
                ->options(collect(app(Assist::class)->quoteLineSuggestions($record)['items'])->mapWithKeys(fn ($i) => [$i['price_item']->id => $i['price_item']->code.' · '.$i['price_item']->name
                    .' — dans '.$i['share'].' % des devis, quantité moyenne '.num($i['quantity'], 2, 'fr').' '.$i['price_item']->unit]))])
            ->action(function (Quote $record, array $data) {
                abort_unless($record->status === 'draft', 403);
                $suggestions = collect(app(Assist::class)->quoteLineSuggestions($record)['items'])->keyBy(fn ($i) => $i['price_item']->id);
                $pos = (int) $record->items()->max('position');
                $added = 0;
                foreach ((array) ($data['items'] ?? []) as $id) {
                    if (! $s = $suggestions->get((int) $id)) {
                        continue;
                    }
                    $pi = $s['price_item'];
                    $record->items()->create(['price_item_id' => $pi->id, 'description' => $pi->name, 'quantity' => max(1, $s['quantity']), 'unit' => $pi->unit,
                        'unit_price' => $pi->unit_price, 'discount_pct' => 0, 'position' => ++$pos]);
                    $added++;
                }
                app(QuoteService::class)->recalculate($record);
                Audit::log('ai.quote_lines_added', $record, ['count' => $added]);
                Notification::make()->title($added ? $added.' ligne(s) ajoutée(s) : vérifiez quantités et prix.' : 'Aucune ligne ajoutée.')->success()->send();
            });
    }
}
