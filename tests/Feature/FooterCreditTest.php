<?php

namespace Tests\Feature;

use App\Filament\Pages\Settings;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FooterCreditTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsAdmin(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create(['is_staff' => true]);
        $admin->assignRole('super_admin');
        $this->actingAs($admin);
    }

    public function test_the_footer_credits_cinefilm_by_default_in_both_languages(): void
    {
        $this->get('/fr')->assertOk()->assertSeeInOrder(['Développé par', 'href="http://cinefilm.pro"', 'CINEFILM'], false);
        $this->get('/en')->assertOk()->assertSeeInOrder(['Developed by', 'href="http://cinefilm.pro"', 'CINEFILM'], false);
    }

    public function test_the_credit_can_be_edited_then_hidden_from_the_back_office(): void
    {
        $this->actingAsAdmin();
        Livewire::test(Settings::class)
            ->set('data.credit.label_fr', 'Conçu par')
            ->set('data.credit.name', 'Nouveau nom')
            ->set('data.credit.url', 'https://example.com/studio')
            ->call('save')->assertHasNoErrors();
        $this->get('/fr')->assertSeeInOrder(['Conçu par', 'href="https://example.com/studio"', 'Nouveau nom'], false)->assertDontSee('CINEFILM');
        $this->get('/en')->assertSeeInOrder(['Developed by', 'Nouveau nom']);

        Livewire::test(Settings::class)->set('data.credit.hidden', true)->call('save')->assertHasNoErrors();
        $this->get('/fr')->assertDontSee('data-credit', false);

        // Un champ vidé reprend la valeur par défaut.
        Livewire::test(Settings::class)->set('data.credit.hidden', false)->set('data.credit.name', '')->call('save')->assertHasNoErrors();
        $this->get('/fr')->assertSee('data-credit', false)->assertSee('CINEFILM');
    }

    public function test_the_credit_link_must_be_a_web_address(): void
    {
        $this->actingAsAdmin();
        foreach (['javascript:alert(1)', 'cinefilm.pro'] as $url) {
            Livewire::test(Settings::class)->set('data.credit.url', $url)->call('save')->assertHasErrors(['data.credit.url']);
        }
        $this->get('/fr')->assertSee('href="http://cinefilm.pro"', false);
    }
}
