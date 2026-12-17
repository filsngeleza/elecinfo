<?php

namespace Tests\Feature;

use App\Models\CaseStudy;
use App\Models\Media;
use App\Models\Post;
use App\Models\PriceItem;
use App\Models\Product;
use App\Models\ProductFile;
use App\Models\Setting;
use App\Services\SettingsRepository;
use App\Support\DemoContent;
use Database\Seeders\ContentSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Contenus de démonstration du site public : visibles, signalés comme fictifs, retirables d'un coup. */
class DemoContentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesAndPermissionsSeeder::class, ContentSeeder::class]);
    }

    public function test_load_is_idempotent_and_everything_is_marked_as_demo(): void
    {
        $this->artisan('elecinfo:demo', ['action' => 'charger'])->assertExitCode(0);
        $this->artisan('elecinfo:demo', ['action' => 'load'])->assertExitCode(0);

        $this->assertSame(9, PriceItem::query()->where('is_demo', true)->count());
        $this->assertSame(6, Product::query()->where('is_demo', true)->count());
        $this->assertSame(4, CaseStudy::query()->where('is_demo', true)->count());
        $this->assertSame(2, Post::query()->where('is_demo', true)->count());

        foreach (Product::query()->where('is_demo', true)->get() as $p) {
            $this->assertStringStartsWith(DemoContent::PREFIX, $p->tr('name', 'fr'));
            $this->assertStringStartsWith(DemoContent::PREFIX, $p->tr('name', 'en'));
        }
        foreach (CaseStudy::query()->where('is_demo', true)->get() as $c) {
            $this->assertStringStartsWith(DemoContent::PREFIX, $c->tr('title', 'fr'));
            $this->assertNull($c->client_id);
            $this->assertNull($c->client_display_name);
            $this->assertTrue($c->isPublished());
        }
        $this->assertTrue(PriceItem::query()->where('is_demo', true)->get()->every(fn ($p) => str_starts_with($p->name, DemoContent::PREFIX)));
        $this->assertTrue(DemoContent::solarPricesActive());
    }

    public function test_public_pages_show_the_demo_badge(): void
    {
        app(DemoContent::class)->load();

        $this->get(route('fr.home'))->assertOk()->assertSee('Exemple fictif (démo)');
        $this->get(route('fr.realisations.index'))->assertOk()->assertSee('[DÉMO] Exemple : installation solaire 5 kVA pour une villa')->assertSee('Exemple fictif (démo)');
        $this->get(route('fr.realisations.show', ['slug' => 'demo-installation-solaire-villa']))->assertOk()
            ->assertSee('ce chantier n&#039;a pas été réalisé', false)->assertSee('sans lien avec un client ou un chantier réel', false);
        $this->get(route('en.projects.index'))->assertOk()->assertSee('Fictitious example (demo)');
        $this->get(route('fr.shop.index'))->assertOk()->assertSee('[DÉMO] Kit solaire 3 kVA (prix fictif)')->assertSee('Exemple fictif (démo)');
        $this->get(route('fr.shop.show', ['slug' => 'demo-kit-solaire-3-kva']))->assertOk()->assertSee('Exemple fictif (démo)');
        $this->get(route('fr.blog.show', ['slug' => 'demo-bien-dimensionner-installation-solaire']))->assertOk()->assertSee('Exemple fictif (démo)');
    }

    public function test_simulator_budget_uses_demo_prices_and_says_so(): void
    {
        $this->get(route('fr.simulator'))->assertOk()->assertDontSee('Prix de démonstration, fictifs');

        app(DemoContent::class)->load();

        $this->get(route('fr.simulator'))->assertOk()->assertSee('Prix de démonstration, fictifs');
        $budget = $this->postJson(route('fr.simulator.compute'), [
            'appliances' => [['name' => 'Réfrigérateur', 'watts' => 150, 'qty' => 1, 'hours_day' => 10, 'hours_night' => 10]],
            'autonomy_days' => 1, 'system_voltage' => 24, 'battery_type' => 'lithium',
        ])->assertOk()->json('budget');
        $this->assertNotNull($budget);
    }

    public function test_remove_deletes_all_demo_content_and_keeps_real_content(): void
    {
        $realItem = PriceItem::query()->create(['code' => 'PV-REEL', 'domain' => 'solaire', 'name' => 'Panneau réel', 'unit' => 'u', 'unit_price' => 140, 'currency' => 'USD', 'is_active' => true]);
        $realPost = Post::query()->create(['slug' => ['fr' => 'reel', 'en' => 'real'], 'title' => ['fr' => 'Article réel', 'en' => 'Real post'], 'status' => 'published']);

        app(DemoContent::class)->load();
        $this->artisan('elecinfo:demo', ['action' => 'retirer'])->assertExitCode(0);

        foreach ([PriceItem::class, Product::class, CaseStudy::class, Post::class] as $model) {
            $this->assertSame(0, $model::query()->where('is_demo', true)->count(), $model);
        }
        $this->assertModelExists($realItem);
        $this->assertModelExists($realPost);
        $this->assertFalse(DemoContent::solarPricesActive());
        $this->assertNull(settings('solar.price_per_wp'));
        $this->get(route('fr.realisations.index'))->assertOk()->assertDontSee('[DÉMO]');
    }

    public function test_real_simulator_prices_are_never_overwritten_or_removed(): void
    {
        $repo = app(SettingsRepository::class);
        $repo->set('solar.price_per_wp', 0.95);

        $counts = app(DemoContent::class)->load();
        $this->assertSame(0, $counts['solar_prices']);
        $this->assertFalse(DemoContent::solarPricesActive());
        $this->assertNull(Setting::query()->where('key', 'solar.price_per_kwh_battery')->first());

        app(DemoContent::class)->load();
        $repo->set('solar.price_per_wp', 0.95);
        app(DemoContent::class)->remove();
        $this->assertEquals(0.95, settings('solar.price_per_wp'));
    }

    public function test_demo_prices_changed_afterwards_are_kept_on_removal(): void
    {
        app(DemoContent::class)->load();
        app(SettingsRepository::class)->set('solar.price_per_wp', 0.8);

        app(DemoContent::class)->remove();

        $this->assertEquals(0.8, settings('solar.price_per_wp'));
        $this->assertNull(Setting::query()->where('key', 'solar.price_per_kva_inverter')->first());
    }

    public function test_consent_rule_still_applies_to_real_case_studies(): void
    {
        $this->expectException(ValidationException::class);

        // Une réalisation marquée démo mais liée à un nom de client n'échappe pas à la règle d'accord écrit.
        CaseStudy::query()->create([
            'kind' => 'realisation', 'domain' => 'solaire', 'slug' => ['fr' => 'x', 'en' => 'x'],
            'title' => ['fr' => DemoContent::PREFIX.'Chantier', 'en' => DemoContent::PREFIX.'Site'],
            'client_display_name' => 'Société réelle', 'status' => 'published', 'is_demo' => true,
        ]);
    }

    public function test_production_requires_force(): void
    {
        $this->app['env'] = 'production';
        $this->artisan('elecinfo:demo', ['action' => 'charger'])->assertExitCode(1);
        $this->assertSame(0, Product::query()->where('is_demo', true)->count());
        $this->artisan('elecinfo:demo', ['action' => 'charger', '--force' => true])->assertExitCode(0);
        $this->assertSame(6, Product::query()->where('is_demo', true)->count());
    }

    public function test_demo_items_get_illustrations_removed_with_the_demo_and_real_images_are_kept(): void
    {
        Storage::fake('public');
        $real = Media::query()->create(['path' => 'media/vraie-photo.webp', 'variants' => [], 'alt' => ['fr' => 'Vraie photo'], 'mime' => 'image/webp', 'size' => 1]);
        Storage::disk('public')->put('media/vraie-photo.webp', 'x');

        $demo = app(DemoContent::class);
        $demo->load();
        $kit = Product::query()->where('sku', 'DEMO-KIT-3K')->first();
        $kit->forceFill(['image_id' => $real->id])->save(); // image réelle choisie depuis la médiathèque
        $demo->load(); // idempotent : pas de doublon, l'image réelle n'est pas remplacée (l'illustration reste en médiathèque)

        $items = collect([Product::class, CaseStudy::class, Post::class])->flatMap(fn ($m) => $m::query()->with('image')->where('is_demo', true)->get());
        $this->assertCount(12, $items);
        $this->assertTrue($items->every(fn ($i) => $i->image !== null));
        $this->assertSame($real->id, $kit->fresh()->image_id);
        $this->assertSame(16, Media::query()->where('path', 'like', DemoContent::MEDIA_DIR.'/%')->count());
        foreach (Media::query()->where('path', 'like', DemoContent::MEDIA_DIR.'/%')->get() as $m) {
            Storage::disk('public')->assertExists($m->path);
            $this->assertMatchesRegularExpression('/^(Illustration|Photo d\'illustration) : /', $m->tr('alt', 'fr'));
        }

        $this->get(route('fr.realisations.index'))->assertOk()->assertSee('/storage/'.DemoContent::MEDIA_DIR.'/realisation-villa-solaire', false);
        $this->get(route('fr.shop.index'))->assertOk()->assertSee(DemoContent::MEDIA_DIR.'/produit-batterie', false);
        $this->assertSame(4, ProductFile::query()->where('kind', 'image')->count()); // photos ajoutées à la galerie, sans doublon
        $this->get(route('fr.shop.show', ['slug' => 'demo-routeur-wifi-professionnel']))->assertOk()
            ->assertSee(DemoContent::MEDIA_DIR.'/produit-routeur-photo', false)->assertSee('Photo d&#039;illustration', false);
        $this->get(route('fr.realisations.show', ['slug' => 'demo-installation-solaire-villa']))->assertOk()
            ->assertSee(DemoContent::MEDIA_DIR.'/realisation-villa-solaire-photo', false);

        $paths = Media::query()->where('path', 'like', DemoContent::MEDIA_DIR.'/%')->pluck('path');
        $counts = $demo->remove();
        $this->assertSame(16, $counts['images']);
        $this->assertSame(0, Media::query()->where('path', 'like', DemoContent::MEDIA_DIR.'/%')->count());
        $paths->each(fn ($p) => Storage::disk('public')->assertMissing($p));
        $this->assertNotNull($real->fresh());
        Storage::disk('public')->assertExists('media/vraie-photo.webp');
    }
}
