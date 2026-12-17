<?php

namespace App\Ai;

use App\Models\AiSuggestion;
use App\Models\QuoteRequest;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Qualification automatique des demandes entrantes (M19) : domaine, priorité et type d'intervention
 * déduits de mots-clés (config/ai.php). La suggestion est affichée à l'équipe, qui la confirme ou la corrige ;
 * le taux de correction est suivi pour juger la fiabilité. Aucune décision n'est prise sans validation.
 */
class RequestClassifier
{
    /** @return array<string, array{value: ?string, confidence: float, matched: list<string>}> */
    public function classify(string $text, bool $ticket): array
    {
        $norm = TextMatch::normalize($text);
        $out = ['domain' => $this->best($norm, (array) config('ai.domains'))];
        if ($ticket) {
            $out['type'] = $this->best($norm, (array) config('ai.types'));
            $urgent = array_values(array_filter((array) config('ai.urgent'), fn ($k) => TextMatch::contains($norm, $k)));
            $high = array_values(array_filter((array) config('ai.high'), fn ($k) => TextMatch::contains($norm, $k)));
            $out['priority'] = match (true) {
                (bool) $urgent => ['value' => 'urgent', 'confidence' => 0.8, 'matched' => $urgent],
                (bool) $high => ['value' => 'high', 'confidence' => 0.6, 'matched' => $high],
                default => ['value' => 'normal', 'confidence' => 0.3, 'matched' => []],
            };
        }

        return $out;
    }

    /** Catégorie ayant le plus de mots-clés trouvés ; confiance = part de ses mots-clés parmi tous ceux trouvés. */
    private function best(string $norm, array $lexicon): array
    {
        $hits = [];
        foreach ($lexicon as $key => $words) {
            $found = array_values(array_filter($words, fn ($k) => TextMatch::contains($norm, $k)));
            if ($found) {
                $hits[$key] = $found;
            }
        }
        if (! $hits) {
            return ['value' => null, 'confidence' => 0.0, 'matched' => []];
        }
        uasort($hits, fn ($a, $b) => count($b) <=> count($a));
        $key = array_key_first($hits);
        $total = array_sum(array_map('count', $hits));

        return ['value' => $key, 'confidence' => round(count($hits[$key]) / $total, 2), 'matched' => $hits[$key]];
    }

    /** Enregistre les suggestions d'une demande ou d'une intervention qui vient d'arriver. */
    public function suggestFor(Model $subject): void
    {
        $isTicket = $subject instanceof Ticket;
        if (! $isTicket && ! $subject instanceof QuoteRequest) {
            return;
        }
        $text = trim(($isTicket ? $subject->title.' ' : '').$subject->description.' '.($isTicket ? $subject->equipment : ''));
        foreach ($this->classify($text, $isTicket) as $field => $s) {
            AiSuggestion::query()->updateOrCreate(
                ['subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey(), 'field' => $field],
                ['suggested' => $s['value'], 'confidence' => $s['confidence'], 'matched' => $s['matched']],
            );
        }
    }

    /** Validation humaine : la valeur retenue est celle de la fiche ; la suggestion est confirmée ou corrigée. */
    public function review(Model $subject, User $by): int
    {
        $n = 0;
        foreach (AiSuggestion::query()->whereMorphedTo('subject', $subject)->where('status', 'pending')->get() as $s) {
            $final = (string) $subject->getAttribute($s->field);
            $s->update(['final' => $final, 'status' => $s->suggested === $final ? 'accepted' : 'corrected', 'reviewed_by' => $by->id, 'reviewed_at' => now()]);
            $n++;
        }

        return $n;
    }

    /** Taux de correction par champ, sur les suggestions validées. */
    public function stats(): array
    {
        return DB::table('ai_suggestions')->whereIn('status', ['accepted', 'corrected'])
            ->selectRaw("field, COUNT(*) as n, SUM(CASE WHEN status = 'corrected' THEN 1 ELSE 0 END) as corrected")
            ->groupBy('field')->get()
            ->mapWithKeys(fn ($r) => [$r->field => ['reviewed' => (int) $r->n, 'corrected' => (int) $r->corrected, 'rate' => $r->n ? round($r->corrected / $r->n * 100, 1) : null]])
            ->all() + ['pending' => AiSuggestion::query()->where('status', 'pending')->count()];
    }
}
