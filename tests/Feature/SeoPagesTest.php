<?php

namespace Tests\Feature;

use App\Models\CaseStudy;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Support\DemoContent;
use App\Support\SeoDefaults;
use Database\Seeders\ContentSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Référencement : chaque page publique a un titre et une description utiles, uniques et de bonne longueur. */
class SeoPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesAndPermissionsSeeder::class, ContentSeeder::class]);
    }

    /** @return list<string> */
    private function sitemapUrls(): array
    {
        Cache::forget('sitemap.xml');
        preg_match_all('#<loc>([^<]+)</loc>#', $this->get('/sitemap.xml')->assertOk()->getContent(), $m);

        return array_values(array_unique(array_map('html_entity_decode', $m[1])));
    }

    private function meta(string $html, string $pattern): string
    {
        preg_match($pattern, $html, $m);

        return html_entity_decode($m[1] ?? '', ENT_QUOTES | ENT_HTML5);
    }

    public function test_every_sitemap_page_has_a_unique_title_and_description_of_good_length(): void
    {
        $urls = $this->sitemapUrls();
        $this->assertGreaterThan(40, count($urls));

        $titles = $descriptions = [];
        foreach ($urls as $url) {
            $html = $this->get(parse_url($url, PHP_URL_PATH))->assertOk()->getContent();
            $title = $this->meta($html, '#<title>([^<]*)</title>#');
            $description = $this->meta($html, '#<meta name="description" content="([^"]*)"#');

            $this->assertNotSame('', $title, $url);
            $this->assertLessThanOrEqual(65, mb_strlen($title), "$url : $title");
            $this->assertGreaterThanOrEqual(50, mb_strlen($description), "$url : $description");
            $this->assertLessThanOrEqual(160, mb_strlen($description), "$url : $description");

            $titles[$title][] = $url;
            $descriptions[$description][] = $url;
        }

        $this->assertSame([], array_filter($titles, fn ($u) => count($u) > 1), 'Titres en double');
        $this->assertSame([], array_filter($descriptions, fn ($u) => count($u) > 1), 'Descriptions en double');
    }

    public function test_default_seo_texts_are_filled_only_where_empty(): void
    {
        $about = Page::query()->where('key', 'about')->firstOrFail();
        $this->assertSame(SeoDefaults::PAGES['about']['title']['fr'], $about->tr('seo_title', 'fr'));

        $about->update(['seo_title' => ['fr' => 'Titre saisi dans l\'administration', 'en' => '']]);
        SeoDefaults::fillEmpty();
        $about->refresh();

        $this->assertSame('Titre saisi dans l\'administration', $about->tr('seo_title', 'fr'));
        $this->assertSame(SeoDefaults::PAGES['about']['title']['en'], $about->tr('seo_title', 'en'));
    }

    public function test_demo_examples_are_not_indexed(): void
    {
        app(DemoContent::class)->load();
        $urls = implode("\n", $this->sitemapUrls());

        $case = CaseStudy::query()->where('is_demo', true)->where('kind', '!=', 'projet')->firstOrFail();
        $post = Post::query()->where('is_demo', true)->firstOrFail();
        $product = Product::query()->where('is_demo', true)->firstOrFail();

        foreach ([
            route('fr.realisations.show', $case->slugFor('fr')),
            route('fr.blog.show', $post->slugFor('fr')),
            route('fr.shop.show', $product->slugFor('fr')),
        ] as $url) {
            $this->assertStringNotContainsString($url, $urls);
            $this->get($url)->assertOk()->assertSee('<meta name="robots" content="noindex', false);
        }
    }

    public function test_static_files_get_long_browser_cache(): void
    {
        $htaccess = file_get_contents(public_path('.htaccess'));

        $this->assertStringContainsString('max-age=31536000, immutable', $htaccess);
        $this->assertStringContainsString('max-age=2592000', $htaccess);
    }
}
