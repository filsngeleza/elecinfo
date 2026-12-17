<?php

namespace App\Ai;

use App\Models\Faq;
use App\Models\Page;
use App\Models\Post;
use App\Models\Service;
use App\Services\SettingsRepository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Assistant du site public (M19). Il ne répond qu'à partir des contenus publiés (services, FAQ, pages, articles) :
 * il renvoie les passages les plus proches de la question avec leur lien. Sans correspondance suffisante,
 * il oriente vers un humain (téléphone, WhatsApp, formulaire de contact). Aucun service externe n'est appelé.
 */
class SiteAssistant
{
    public static function enabled(): bool
    {
        return (bool) app(SettingsRepository::class)->get('ai_assistant_enabled', false);
    }

    /** @return list<array{title: string, text: string, url: string}> */
    private function corpus(string $locale): array
    {
        $docs = [];
        foreach (Service::query()->published()->get() as $s) {
            $docs[] = ['title' => (string) $s->tr('title', $locale), 'text' => trim($s->tr('summary', $locale).' '.$s->tr('body', $locale).' '.$this->flatten($s->trRaw('offers', $locale)).' '.$this->flatten($s->trRaw('faq', $locale))),
                'url' => route($locale.'.services.show', $s->slugFor($locale))];
        }
        foreach (Faq::query()->where('is_visible', true)->get() as $f) {
            $docs[] = ['title' => (string) $f->tr('question', $locale), 'text' => (string) $f->tr('answer', $locale), 'url' => route($locale.'.faq')];
        }
        foreach (Page::query()->published()->get() as $p) {
            if (Route::has($locale.'.'.$p->key)) {
                $docs[] = ['title' => (string) $p->tr('title', $locale), 'text' => trim($p->tr('intro', $locale).' '.$this->flatten($p->trRaw('blocks', $locale))), 'url' => route($locale.'.'.$p->key)];
            }
        }
        foreach (Post::query()->published()->get() as $p) {
            $docs[] = ['title' => (string) $p->tr('title', $locale), 'text' => trim($p->tr('excerpt', $locale).' '.$p->tr('body', $locale)), 'url' => route($locale.'.blog.show', $p->slugFor($locale))];
        }

        return array_values(array_filter($docs, fn ($d) => $d['title'] !== '' && filled($d['url'])));
    }

    private function flatten(mixed $v): string
    {
        if (is_array($v)) {
            return implode(' ', array_map(fn ($x) => $this->flatten($x), $v));
        }

        return is_scalar($v) ? (string) $v : '';
    }

    /**
     * @return array{answered: bool, results: list<array{title: string, excerpt: string, url: string}>}
     */
    public function ask(string $question, string $locale = 'fr'): array
    {
        $words = TextMatch::words($question);
        $min = (float) config('ai.assistant.min_score');
        $scored = [];
        foreach ($this->corpus($locale) as $d) {
            $s = TextMatch::score($words, $d['title'], $d['text']);
            if ($s['score'] >= $min && $s['coverage'] >= 0.5) {
                $scored[] = [...$d, 'score' => $s['score'] + $s['coverage']];
            }
        }
        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);
        $results = array_map(fn ($d) => ['title' => $d['title'], 'excerpt' => TextMatch::snippet($d['text'] ?: $d['title'], $words), 'url' => $d['url']],
            array_slice($scored, 0, (int) config('ai.assistant.max_results')));

        if (Cache::add('ai.assistant.purged', true, now()->addDay())) {
            self::purge(); // sans tâche planifiée fréquente (OVH) : purge au plus une fois par jour
        }
        DB::table('ai_assistant_logs')->insert(['question' => mb_substr(trim($question), 0, 500), 'locale' => $locale, 'answered' => (bool) $results,
            'results' => json_encode(array_column($results, 'url')), 'created_at' => now()]);

        return ['answered' => (bool) $results, 'results' => $results];
    }

    /** Purge des questions enregistrées au-delà de la durée de conservation. */
    public static function purge(): int
    {
        return DB::table('ai_assistant_logs')->where('created_at', '<', now()->subDays((int) config('ai.assistant.log_days')))->delete();
    }
}
