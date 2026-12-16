<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mesure d'audience interne, sans cookie et sans donnée personnelle (ENF-SEO-02).
 * Seuls des compteurs journaliers agrégés sont enregistrés : page, source de la visite, type d'appareil, langue.
 * Aucune adresse IP, aucun identifiant, aucune empreinte : rien ne permet de suivre une personne.
 * Les signaux « Do Not Track » et « Global Privacy Control » sont respectés, les robots ignorés.
 */
class VisitStats
{
    public const DIMENSIONS = ['page', 'source', 'device', 'locale'];

    public const DIRECT = '(accès direct)';

    private const BOTS = '/bot|crawl|spider|slurp|mediapartners|lighthouse|pagespeed|headless|phantom|preview|facebookexternalhit|whatsapp|telegram|discord|skype|curl|wget|python|java\/|go-http|okhttp|axios|node-fetch|uptime|monitor|pingdom|statuscake|feed|scan|check/i';

    public function shouldRecord(Request $request, Response $response): bool
    {
        if (! config('services.analytics.internal', true) || ! $request->isMethod('GET') || $response->getStatusCode() !== 200) {
            return false;
        }
        $name = (string) $request->route()?->getName();
        if (! preg_match('/^(fr|en)\./', $name)) {
            return false; // seulement les pages publiques du site
        }
        if (! str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            return false;
        }
        $ua = (string) $request->userAgent();
        if ($ua === '' || preg_match(self::BOTS, $ua)) {
            return false;
        }
        if ($request->header('DNT') === '1' || $request->header('Sec-GPC') === '1') {
            return false;
        }
        if (in_array(strtolower((string) ($request->header('Sec-Purpose') ?? $request->header('Purpose'))), ['prefetch', 'prerender'], true)) {
            return false;
        }

        return ! ($request->user()?->is_staff); // l'équipe ELECINFO ne fausse pas les chiffres
    }

    public function record(Request $request): void
    {
        $source = $this->source($request);
        $entry = $source !== null ? 1 : 0;
        $values = [
            'page' => Str::limit('/'.ltrim($request->path(), '/'), 180, ''),
            'device' => $this->device((string) $request->userAgent()),
            'locale' => app()->getLocale(),
        ];
        if ($source !== null) {
            $values['source'] = $source;
        }

        $day = Carbon::now(config('elecinfo.timezone', 'Africa/Kinshasa'))->toDateString();
        $rows = [];
        foreach ($values as $dimension => $value) {
            $rows[] = ['day' => $day, 'dimension' => $dimension, 'value' => $value, 'views' => $dimension === 'source' ? 0 : 1, 'entries' => $entry];
        }

        // Insertion ou incrément atomique (MySQL : ON DUPLICATE KEY UPDATE, SQLite : ON CONFLICT).
        foreach ($rows as $row) {
            DB::table('site_stats')->upsert([$row], ['day', 'dimension', 'value'], [
                'views' => DB::raw('views + '.(int) $row['views']),
                'entries' => DB::raw('entries + '.(int) $row['entries']),
            ]);
        }
    }

    /** Source de la visite si la page est une entrée sur le site, null pour une navigation interne. */
    public function source(Request $request): ?string
    {
        $utm = trim((string) $request->query('utm_source'));
        if ($utm !== '') {
            return Str::limit(Str::lower(preg_replace('/[^\w.\- ]+/u', '', $utm)), 60, '');
        }
        $ref = (string) $request->headers->get('referer');
        if ($ref === '') {
            return self::DIRECT;
        }
        $host = strtolower((string) parse_url($ref, PHP_URL_HOST));
        if ($host === '') {
            return self::DIRECT;
        }
        $own = array_filter([strtolower($request->getHost()), strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST))]);
        $bare = fn (string $h) => preg_replace('/^(www|m|l|lm)\./', '', $h);
        foreach ($own as $o) {
            if ($bare($host) === $bare($o)) {
                return null;
            }
        }

        return Str::limit($bare($host), 100, '');
    }

    public function device(string $ua): string
    {
        if (preg_match('/ipad|tablet|playbook|silk|(android(?!.*mobile))/i', $ua)) {
            return 'tablette';
        }
        if (preg_match('/mobi|iphone|ipod|android|blackberry|opera mini|iemobile|kaios/i', $ua)) {
            return 'mobile';
        }

        return 'ordinateur';
    }

    /** Synthèse sur une période : totaux, série quotidienne et classements par dimension. */
    public function summary(int $days): array
    {
        $tz = config('elecinfo.timezone', 'Africa/Kinshasa');
        $to = Carbon::now($tz)->startOfDay();
        $from = $to->copy()->subDays($days - 1);
        $prevFrom = $from->copy()->subDays($days);

        $base = fn ($a, $b) => DB::table('site_stats')->whereBetween('day', [$a->toDateString(), $b->toDateString()]);

        $totals = fn ($a, $b) => (array) ($base($a, $b)->where('dimension', 'page')->selectRaw('coalesce(sum(views),0) as views, coalesce(sum(entries),0) as entries')->first() ?? ['views' => 0, 'entries' => 0]);
        $cur = $totals($from, $to);
        $prev = $totals($prevFrom, $from->copy()->subDay());

        $daily = $base($from, $to)->where('dimension', 'page')->groupBy('day')->selectRaw('day, sum(views) as views, sum(entries) as entries')->pluck('views', 'day');
        $series = [];
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $series[$d->toDateString()] = (int) ($daily[$d->toDateString()] ?? 0);
        }

        $top = fn (string $dim, string $metric, int $limit) => $base($from, $to)->where('dimension', $dim)
            ->groupBy('value')->selectRaw('value, sum(views) as views, sum(entries) as entries')
            ->orderByDesc($metric)->limit($limit)->get()->map(fn ($r) => (array) $r)->all();

        return [
            'from' => $from, 'to' => $to,
            'views' => (int) $cur['views'], 'entries' => (int) $cur['entries'],
            'prev_views' => (int) $prev['views'], 'prev_entries' => (int) $prev['entries'],
            'series' => $series,
            'pages' => $top('page', 'views', 15),
            'sources' => $top('source', 'entries', 10),
            'devices' => $top('device', 'views', 3),
            'locales' => $top('locale', 'views', 2),
        ];
    }
}
