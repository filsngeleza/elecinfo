<?php

namespace Tests\Feature;

use Database\Seeders\ContentSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Site installable comme application (PWA) : manifeste complet et invitation à installer sur les pages publiques. */
class InstallableAppTest extends TestCase
{
    use RefreshDatabase;

    public function test_manifest_meets_browser_install_criteria(): void
    {
        $m = $this->get('/manifest.webmanifest')->assertOk()
            ->assertHeader('Content-Type', 'application/manifest+json')->json();

        $this->assertSame('/', $m['id']);
        $this->assertSame('standalone', $m['display']);
        $this->assertNotEmpty($m['start_url']);
        $sizes = collect($m['icons'])->where('purpose', null)->pluck('sizes')->all();
        $this->assertContains('192x192', $sizes);
        $this->assertContains('512x512', $sizes);
        foreach ($m['icons'] as $icon) {
            $this->assertFileExists(public_path(parse_url($icon['src'], PHP_URL_PATH)));
        }
        $this->assertFileExists(public_path('sw.js'));
    }

    public function test_public_pages_offer_to_install_the_app_in_both_languages(): void
    {
        $this->seed([RolesAndPermissionsSeeder::class, ContentSeeder::class]);

        $this->get('/fr')->assertOk()
            ->assertSee('data-install-app', false)
            ->assertSee('data-install-link', false)
            ->assertSee('rel="manifest"', false)
            ->assertSee('Installer l&#039;application ELECINFO', false);

        $this->get('/en')->assertOk()->assertSee('Install the ELECINFO app');
    }
}
