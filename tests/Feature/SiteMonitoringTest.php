<?php

namespace Tests\Feature;

use App\Models\Service;
use App\Models\User;
use App\Services\ErrorAlert;
use App\Services\SiteHealth;
use App\Services\VisitStats;
use Database\Seeders\ContentSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** SEO technique, statistiques de visite sans cookie, santé du site et alertes d'erreur. */
class SiteMonitoringTest extends TestCase
{
    use RefreshDatabase;

    private const BROWSER = 'Mozilla/5.0 (Linux; Android 14; SM-A155F) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesAndPermissionsSeeder::class, ContentSeeder::class]);
    }

    private function stat(string $dimension, string $value): ?object
    {
        return DB::table('site_stats')->where('dimension', $dimension)->where('value', $value)->first();
    }

    private function staff(string $role): User
    {
        $u = User::factory()->create(['is_staff' => true, 'is_active' => true]);
        $u->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $u->assignRole($role);

        return $u;
    }

    // --- Adresse unique (SEO) ---

    public function test_other_hosts_are_redirected_permanently_to_the_canonical_host(): void
    {
        config(['app.url' => 'https://www.elecinfo.pro', 'app.force_canonical_host' => true]);

        $this->get('https://elecinfo.pro/fr/services?x=1')->assertStatus(301)->assertRedirect('https://www.elecinfo.pro/fr/services?x=1');
        $this->get('https://www.elecinfo.pro/fr')->assertOk();
    }

    public function test_canonical_redirect_is_off_unless_enabled(): void
    {
        config(['app.url' => 'https://www.elecinfo.pro', 'app.force_canonical_host' => false]);

        $this->get('https://elecinfo.pro/fr')->assertOk();
    }

    // --- Métadonnées ---

    public function test_share_image_verification_tags_and_service_schema(): void
    {
        config(['services.site_verification.google' => 'abc123', 'services.site_verification.bing' => 'B1NG']);

        $this->get('/fr')->assertOk()
            ->assertSee('elecinfo_partage_fr_1200x630.jpg', false)
            ->assertSee('<meta name="google-site-verification" content="abc123">', false)
            ->assertSee('<meta name="msvalidate.01" content="B1NG">', false)
            ->assertSee('"@type":"WebSite"', false);
        $this->get('/en')->assertSee('elecinfo_partage_en_1200x630.jpg', false);
        $this->assertFileExists(public_path('brand/elecinfo_partage_fr_1200x630.jpg'));
        $this->assertFileExists(public_path('brand/elecinfo_partage_en_1200x630.jpg'));

        $service = Service::query()->published()->firstOrFail();
        $this->get(route('fr.services.show', $service->slugFor('fr')))->assertOk()
            ->assertSee('"@type":"Service"', false)
            ->assertSee('"areaServed":{"@type":"City","name":"Kinshasa"}', false);
    }

    public function test_verification_tags_are_absent_when_not_configured(): void
    {
        $this->get('/fr')->assertDontSee('google-site-verification', false)->assertDontSee('msvalidate.01', false);
    }

    // --- Statistiques de visite ---

    public function test_a_visit_from_google_is_counted_without_cookie_or_personal_data(): void
    {
        $this->withHeaders(['User-Agent' => self::BROWSER, 'Referer' => 'https://www.google.com/'])->get('/fr')->assertOk();

        $this->assertSame(1, (int) $this->stat('page', '/fr')->views);
        $this->assertSame(1, (int) $this->stat('page', '/fr')->entries);
        $this->assertSame(1, (int) $this->stat('source', 'google.com')->entries);
        $this->assertSame(1, (int) $this->stat('device', 'mobile')->views);
        $this->assertSame(1, (int) $this->stat('locale', 'fr')->views);

        // Aucune colonne ne peut contenir d'adresse IP ou d'identifiant.
        $this->assertEqualsCanonicalizing(['id', 'day', 'dimension', 'value', 'views', 'entries'], array_keys((array) DB::table('site_stats')->first()));
    }

    public function test_internal_navigation_adds_a_view_but_not_a_visit(): void
    {
        $this->withHeaders(['User-Agent' => self::BROWSER])->get('/fr/contact');
        $this->withHeaders(['User-Agent' => self::BROWSER, 'Referer' => url('/fr')])->get('/fr/contact');

        $row = $this->stat('page', '/fr/contact');
        $this->assertSame(2, (int) $row->views);
        $this->assertSame(1, (int) $row->entries);
        $this->assertSame(1, (int) $this->stat('source', VisitStats::DIRECT)->entries);
    }

    public function test_robots_privacy_signals_staff_errors_and_back_office_are_not_counted(): void
    {
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'])->get('/fr');
        $this->withHeaders(['User-Agent' => 'WhatsApp/2.23.20.0'])->get('/fr');
        $this->withHeaders(['User-Agent' => self::BROWSER, 'DNT' => '1'])->get('/fr');
        $this->withHeaders(['User-Agent' => self::BROWSER, 'Sec-GPC' => '1'])->get('/fr');
        $this->withHeaders(['User-Agent' => self::BROWSER, 'Sec-Purpose' => 'prefetch'])->get('/fr');
        $this->withHeaders(['User-Agent' => self::BROWSER])->get('/fr/page-inexistante')->assertNotFound();
        $this->withHeaders(['User-Agent' => self::BROWSER])->get('/sitemap.xml');
        $this->actingAs($this->staff('editeur_contenu'))->withHeaders(['User-Agent' => self::BROWSER])->get('/fr');

        $this->assertSame(0, DB::table('site_stats')->count());
    }

    public function test_device_detection(): void
    {
        $s = app(VisitStats::class);
        $this->assertSame('mobile', $s->device(self::BROWSER));
        $this->assertSame('tablette', $s->device('Mozilla/5.0 (iPad; CPU OS 17_0 like Mac OS X)'));
        $this->assertSame('tablette', $s->device('Mozilla/5.0 (Linux; Android 13; SM-X200) AppleWebKit/537.36 Chrome/120 Safari/537.36'));
        $this->assertSame('ordinateur', $s->device('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131 Safari/537.36'));
    }

    public function test_summary_totals_and_previous_period(): void
    {
        $today = now(config('elecinfo.timezone'))->toDateString();
        $old = now(config('elecinfo.timezone'))->subDays(10)->toDateString();
        DB::table('site_stats')->insert([
            ['day' => $today, 'dimension' => 'page', 'value' => '/fr', 'views' => 12, 'entries' => 5],
            ['day' => $today, 'dimension' => 'page', 'value' => '/fr/contact', 'views' => 3, 'entries' => 1],
            ['day' => $today, 'dimension' => 'source', 'value' => 'google.com', 'views' => 0, 'entries' => 4],
            ['day' => $old, 'dimension' => 'page', 'value' => '/fr', 'views' => 7, 'entries' => 2],
        ]);

        $s = app(VisitStats::class)->summary(7);
        $this->assertSame(15, $s['views']);
        $this->assertSame(6, $s['entries']);
        $this->assertSame(7, $s['prev_views']);
        $this->assertCount(7, $s['series']);
        $this->assertSame('/fr', $s['pages'][0]['value']);
        $this->assertSame('google.com', $s['sources'][0]['value']);
    }

    public function test_statistics_and_health_pages_follow_permissions(): void
    {
        $this->actingAs($this->staff('editeur_contenu'));
        $this->get('/admin/statistiques')->assertOk()->assertSee('Pages vues');
        $this->get('/admin/sante-du-site')->assertForbidden();

        $this->actingAs($this->staff('administrateur'));
        $this->get('/admin/sante-du-site')->assertOk()->assertSee('État général')->assertSee('Base de données');

        $this->actingAs($this->staff('technicien'));
        $this->get('/admin/statistiques')->assertForbidden();
    }

    // --- Santé ---

    public function test_public_health_endpoint_reports_status_without_details_or_session(): void
    {
        $r = $this->getJson('/sante')->assertOk()->assertJsonStructure(['status', 'checks' => ['database', 'cache', 'storage', 'disk', 'errors', 'mail', 'config'], 'release', 'time']);
        $this->assertContains($r->json('status'), ['ok', 'warning']);
        $this->assertSame('ok', $r->json('checks.database'));
        $this->assertStringNotContainsString('PHP', $r->getContent()); // pas de détail technique en public
        $r->assertCookieMissing(config('session.cookie'));
    }

    public function test_overall_status_is_fail_only_for_critical_checks(): void
    {
        $h = app(SiteHealth::class);
        $ok = ['status' => 'ok', 'label' => '', 'detail' => ''];
        $this->assertSame('ok', $h->overall(['database' => $ok, 'storage' => $ok, 'mail' => $ok]));
        $this->assertSame('warning', $h->overall(['database' => $ok, 'storage' => $ok, 'mail' => ['status' => 'fail'] + $ok]));
        $this->assertSame('fail', $h->overall(['database' => ['status' => 'fail'] + $ok, 'storage' => $ok]));
    }

    public function test_error_entries_are_read_from_the_log(): void
    {
        $file = storage_path('logs/laravel-test-'.uniqid().'.log');
        file_put_contents($file, implode("\n", [
            '['.now()->subHour()->format('Y-m-d H:i:s').'] production.ERROR: Connexion SMTP refusée {"exception":"..."}',
            '#0 /trace/line',
            '['.now()->subMinutes(5)->format('Y-m-d H:i:s').'] production.WARNING: simple avertissement',
            '['.now()->subMinutes(2)->format('Y-m-d H:i:s').'] production.CRITICAL: Base indisponible',
        ])."\n");

        try {
            $entries = app(SiteHealth::class)->errorEntries(hours: 24, limit: 10);
            $messages = array_column($entries, 'message');
            $this->assertContains('Base indisponible', $messages);
            $this->assertContains('Connexion SMTP refusée {"exception":"..."}', $messages);
            $this->assertNotContains('simple avertissement', $messages);
            $this->assertSame('Base indisponible', $entries[0]['message']); // du plus récent au plus ancien
        } finally {
            @unlink($file);
        }
    }

    public function test_error_alert_is_sent_once_per_error_and_only_in_production(): void
    {
        config(['elecinfo.alerts.email' => 'alertes@example.test', 'elecinfo.alerts.cache_store' => 'array', 'mail.default' => 'array']);
        $sent = fn () => app('mailer')->getSymfonyTransport()->messages()->count();
        $e = new \RuntimeException('Panne de test');

        app(ErrorAlert::class)->notify($e);
        $this->assertSame(0, $sent(), 'pas d\'alerte hors production');

        $this->app['env'] = 'production';
        app(ErrorAlert::class)->notify($e);
        app(ErrorAlert::class)->notify($e);
        $this->assertSame(1, $sent(), 'une seule alerte par erreur identique et par heure');

        $msg = app('mailer')->getSymfonyTransport()->messages()->first()->getOriginalMessage();
        $this->assertSame('alertes@example.test', $msg->getTo()[0]->getAddress());
        $this->assertStringContainsString('Panne de test', $msg->getSubject());
    }

    public function test_acknowledged_errors_no_longer_count_in_the_24h_check(): void
    {
        $file = storage_path('logs/laravel-test-'.uniqid().'.log');
        file_put_contents($file, '['.now()->subHour()->format('Y-m-d H:i:s').'] production.ERROR: Failed to authenticate on SMTP server'."\n");

        try {
            $h = app(SiteHealth::class);
            $this->assertNotSame('ok', $h->checks()['errors']['status']);

            $this->travel(1)->minutes();
            $h->acknowledgeErrors();
            $entries = $h->errorEntries(hours: 24, limit: 10);
            $this->assertTrue($entries[0]['resolved']);
            $this->assertSame('ok', $h->checks()['errors']['status']);
            $this->assertStringContainsString('marquée(s) comme résolue(s)', $h->checks()['errors']['detail']);

            // Une nouvelle erreur après l'acquittement compte de nouveau.
            file_put_contents($file, '['.now()->addMinute()->format('Y-m-d H:i:s').'] production.ERROR: Nouvelle panne'."\n", FILE_APPEND);
            $this->travel(2)->minutes();
            $this->assertSame('warning', $h->checks()['errors']['status']);
            $this->assertStringContainsString('1 erreur(s) non résolue(s)', $h->checks()['errors']['detail']);
        } finally {
            @unlink($file);
        }
    }

    public function test_health_page_actions_send_test_mail_and_acknowledge_errors(): void
    {
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $admin = \App\Models\User::factory()->create(['is_staff' => true, 'is_active' => true, 'email' => 'admin@example.test']);
        $admin->assignRole('administrateur');
        $admin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $this->actingAs($admin);
        config(['mail.default' => 'array']);

        $file = storage_path('logs/laravel-test-'.uniqid().'.log');
        file_put_contents($file, '['.now()->subMinutes(10)->format('Y-m-d H:i:s').'] production.ERROR: Échec SMTP'."\n");
        try {
            \Livewire\Livewire::test(\App\Filament\Pages\SiteHealthPage::class)
                ->callAction('refresh')->assertNotified()
                ->callAction('testMail')->assertHasNoActionErrors()->assertNotified('E-mail de test envoyé à admin@example.test');
            \Livewire\Livewire::test(\App\Filament\Pages\SiteHealthPage::class)
                ->assertActionVisible('acknowledgeErrors')
                ->callAction('acknowledgeErrors')->assertNotified()
                ->assertActionHidden('acknowledgeErrors');

            $sent = app('mailer')->getSymfonyTransport()->messages();
            $this->assertCount(1, $sent);
            $this->assertSame('ELECINFO : e-mail de test', $sent->first()->getOriginalMessage()->getSubject());
            $this->assertNotNull(app(SiteHealth::class)->acknowledgedAt());
            $this->assertDatabaseHas('audit_logs', ['event' => 'health.errors_acknowledged', 'user_id' => $admin->id]);
        } finally {
            @unlink($file);
        }
    }
}
