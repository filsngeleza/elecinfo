<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\CaseStudy;
use App\Models\JobOffer;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Models\Service;
use App\Models\ShopCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/** Sitemap XML avec hreflang, robots.txt, manifeste PWA et page hors ligne (ENF-SEO-01, ENF-PWA-01). */
class SeoController extends Controller
{
    public function sitemap(): Response
    {
        $xml = Cache::remember('sitemap.xml', 300, function () {
            $locales = array_keys(config('elecinfo.locales'));
            $entries = [];
            $add = function (callable $url, $lastmod = null) use (&$entries, $locales) {
                $alts = [];
                foreach ($locales as $l) {
                    $alts[$l] = $url($l);
                }
                $entries[] = ['alts' => $alts, 'lastmod' => $lastmod];
            };

            foreach (['home', 'services.index', 'realisations.index', 'projects.index', 'shop.index', 'quote.create', 'intervention.create', 'simulator', 'partners', 'blog.index', 'faq', 'careers.index', 'contact'] as $r) {
                $add(fn ($l) => route($l.'.'.$r));
            }
            foreach (Page::query()->published()->whereNotNull('key')->get() as $p) {
                $add(fn ($l) => route($l.'.'.$p->key), $p->updated_at);
            }
            foreach (Service::query()->published()->get() as $s) {
                $add(fn ($l) => route($l.'.services.show', $s->slugFor($l)), $s->updated_at);
            }
            foreach (CaseStudy::query()->published()->where('is_demo', false)->get() as $c) {
                $add(fn ($l) => route($l.'.'.($c->kind === 'projet' ? 'projects' : 'realisations').'.show', $c->slugFor($l)), $c->updated_at);
            }
            foreach (Post::query()->published()->where('is_demo', false)->get() as $p) {
                $add(fn ($l) => route($l.'.blog.show', $p->slugFor($l)), $p->updated_at);
            }
            foreach (Product::query()->published()->where('is_demo', false)->get() as $p) {
                $add(fn ($l) => route($l.'.shop.show', $p->slugFor($l)), $p->updated_at);
            }
            foreach (ShopCategory::query()->get() as $c) {
                $add(fn ($l) => route($l.'.shop.category', $c->slugFor($l)), $c->updated_at);
            }
            foreach (JobOffer::query()->published()->get() as $j) {
                $add(fn ($l) => route($l.'.careers.show', $j->slugFor($l)), $j->updated_at);
            }

            return view('seo.sitemap', ['entries' => $entries])->render();
        });

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function robots(): Response
    {
        $lines = app()->isProduction()
            ? ['User-agent: *', 'Disallow: /admin', 'Disallow: /fichiers', 'Disallow: /webmail', 'Disallow: /fr/espace-client', 'Disallow: /en/client-area', 'Disallow: /fr/devis/', 'Disallow: /en/quote/', '', 'Sitemap: '.route('sitemap')]
            : ['User-agent: *', 'Disallow: /'];

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function manifest(): JsonResponse
    {
        return response()->json([
            'id' => '/',
            'name' => 'ELECINFO',
            'short_name' => 'ELECINFO',
            'description' => 'Énergie · Électricité · Technologies',
            'start_url' => '/?source=pwa',
            'scope' => '/',
            'display' => 'standalone',
            'display_override' => ['standalone', 'minimal-ui'],
            'orientation' => 'any',
            'categories' => ['business', 'utilities'],
            'background_color' => '#FFFFFF',
            'theme_color' => '#0B5E33',
            'lang' => 'fr',
            'icons' => [
                ['src' => asset('icons/pwa-icon_192px.png'), 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => asset('icons/pwa-icon_512px.png'), 'sizes' => '512x512', 'type' => 'image/png'],
                ['src' => asset('icons/pwa-icon-maskable_192px.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'maskable'],
                ['src' => asset('icons/pwa-icon-maskable_512px.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
            'shortcuts' => [
                ['name' => 'Demander un devis', 'url' => '/fr/demande-de-devis'],
                ['name' => 'Signaler une panne', 'url' => '/fr/demande-intervention'],
                ['name' => 'Simulateur solaire', 'url' => '/fr/simulateur-solaire'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json']);
    }

    public function offline(): View
    {
        app()->setLocale('fr');

        return view('site.offline');
    }
}
