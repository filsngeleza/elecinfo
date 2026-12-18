<?php

namespace Tests\Feature;

use App\Models\Popup;
use App\Models\User;
use App\Services\SettingsRepository;
use Database\Seeders\ContentSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Pop-up publicitaires (règles d'affichage, statistiques) et bouton WhatsApp flottant. */
class PopupAndWhatsAppTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesAndPermissionsSeeder::class, ContentSeeder::class]);
    }

    private function popup(array $attrs = []): Popup
    {
        return Popup::query()->create($attrs + [
            'name' => 'Promo test',
            'title' => ['fr' => 'Offre kits solaires', 'en' => 'Solar kit offer'],
            'body' => ['fr' => 'Profitez de notre offre.', 'en' => 'Enjoy our offer.'],
            'cta_label' => ['fr' => 'Voir l\'offre', 'en' => 'See the offer'],
            'cta_url' => '/fr/boutique',
            'status' => 'published',
        ]);
    }

    public function test_no_popup_by_default(): void
    {
        $this->get(route('fr.home'))->assertOk()->assertDontSee('data-popup>', false);
    }

    public function test_published_popup_is_shown_in_the_visitor_language(): void
    {
        $p = $this->popup();
        $this->get(route('fr.home'))->assertOk()->assertSee('data-popup>', false)->assertSee('Offre kits solaires')->assertSee(route('popup.click', $p), false);
        $this->get(route('en.home'))->assertOk()->assertSee('Solar kit offer')->assertSee('See the offer');
        $this->get(route('fr.contact'))->assertOk()->assertSee('Offre kits solaires');
    }

    public function test_publication_rules_are_evaluated_at_request_time(): void
    {
        $this->popup(['status' => 'draft', 'name' => 'Brouillon', 'title' => ['fr' => 'Brouillon visible ?']]);
        $this->popup(['publish_at' => now()->addDay(), 'title' => ['fr' => 'Pas encore']]);
        $this->popup(['unpublish_at' => now()->subMinute(), 'title' => ['fr' => 'Déjà fini']]);

        $this->get(route('fr.home'))->assertOk()->assertDontSee('data-popup>', false);

        $this->travel(2)->days();
        $this->get(route('fr.home'))->assertSee('Pas encore');
    }

    public function test_home_only_popup_and_priority(): void
    {
        $this->popup(['pages' => 'home', 'title' => ['fr' => 'Accueil seulement'], 'position' => 0]);
        $this->popup(['title' => ['fr' => 'Partout'], 'position' => 5]);

        $this->get(route('fr.home'))->assertSee('Accueil seulement')->assertDontSee('Partout');
        $this->get(route('fr.contact'))->assertSee('Partout')->assertDontSee('Accueil seulement');
    }

    public function test_click_is_counted_and_redirects_to_the_destination(): void
    {
        $p = $this->popup();
        $updated = $p->updated_at;
        $this->travel(1)->minutes();

        $this->get(route('popup.click', $p))->assertRedirect(url('/fr/boutique'));
        $this->post(route('popup.view', $p))->assertNoContent();

        $p->refresh();
        $this->assertSame(1, $p->clicks_count);
        $this->assertSame(1, $p->views_count);
        // Les compteurs ne changent pas la clé d'affichage : le pop-up déjà vu ne réapparaît pas.
        $this->assertTrue($p->updated_at->equalTo($updated));

        $draft = $this->popup(['status' => 'draft', 'cta_url' => 'https://example.org/promo']);
        $this->get(route('popup.click', $draft))->assertRedirect('https://example.org/promo');
        $this->assertSame(0, $draft->refresh()->clicks_count);

        $noLink = $this->popup(['cta_url' => null]);
        $this->get(route('popup.click', $noLink))->assertNotFound();
    }

    public function test_whatsapp_chat_window_prefills_the_current_page(): void
    {
        $this->get(route('fr.contact'))->assertOk()
            ->assertSee('data-whatsapp', false)
            ->assertSee("https://wa.me/243816861600?text=", false)
            ->assertSee('Bonjour ELECINFO, je vous écris depuis la page « Contacter ELECINFO à Kinshasa ».')
            ->assertSee('Bienvenue chez <strong class="text-energy">ELECINFO</strong>', false)
            ->assertSee('Bonjour, je voudrais un devis pour une installation solaire.')
            ->assertSee('En ligne · Répond rapidement')
            ->assertSee('aria-label="Nous appeler"', false)
            ->assertSee('Propulsé par WhatsApp');
        $this->get(route('en.contact'))
            ->assertSee('Hello ELECINFO, I am writing to you from the “Contact ELECINFO in Kinshasa” page.')
            ->assertSee('Hello, I would like a quote for a solar installation.')
            ->assertSee('Powered by WhatsApp');
    }

    public function test_phone_tab_bar_gives_direct_actions(): void
    {
        $this->get(route('fr.home'))->assertOk()
            ->assertSee('data-tabbar', false)
            ->assertSee('href="'.route('fr.quote.create').'"', false)
            ->assertSee('href="tel:+243816861600"', false)
            ->assertSee("\$dispatch('open-whatsapp')", false)
            ->assertSee('@open-whatsapp.window="show()"', false);

        // Sans numéro WhatsApp : pas d'onglet WhatsApp, la barre reste.
        app(SettingsRepository::class)->set('whatsapp.enabled', false);
        $this->get(route('fr.home'))->assertOk()->assertSee('data-tabbar', false)->assertDontSee("\$dispatch('open-whatsapp')", false);
    }

    public function test_whatsapp_chat_window_follows_back_office_settings(): void
    {
        $repo = app(SettingsRepository::class);
        $repo->set('whatsapp.greeting', ['fr' => 'Besoin d\'un devis ?']);
        $repo->set('whatsapp.message', ['fr' => 'Bonjour, devis pour :page']);
        $repo->set('whatsapp.status', ['fr' => 'En ligne de 8 h à 17 h']);
        $repo->set('whatsapp.quick_replies', ['fr' => ['Question A', 'Question B']]);
        $repo->set('whatsapp.show_call', false);
        $this->get(route('fr.contact'))
            ->assertSee('Besoin d&#039;un devis ?', false)
            ->assertSee('Bonjour, devis pour Contacter ELECINFO à Kinshasa')
            ->assertSee('En ligne de 8 h à 17 h')
            ->assertSee('Question B')
            ->assertDontSee('installation solaire.')
            ->assertDontSee('aria-label="Nous appeler"', false);
        // Langue sans messages rapides saisis : reprise de la langue par défaut.
        $this->get(route('en.contact'))->assertSee('Question A');

        $repo->set('whatsapp.enabled', false);
        $this->get(route('fr.contact'))->assertOk()->assertDontSee('data-whatsapp', false);

        $repo->set('whatsapp.enabled', true);
        $repo->set('company.whatsapp', '');
        config(['elecinfo.company.whatsapp' => null]);
        $this->get(route('fr.contact'))->assertOk()->assertDontSee('data-whatsapp', false);
    }

    public function test_back_office_screens_require_content_permission(): void
    {
        $p = $this->popup();
        $editor = User::factory()->create(['is_staff' => true, 'is_active' => true]);
        $editor->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $editor->assignRole('editeur_contenu');
        $this->actingAs($editor);
        foreach (['/admin/popups', '/admin/popups/create', "/admin/popups/{$p->id}/edit", '/admin/bouton-whatsapp'] as $url) {
            $this->get($url)->assertOk();
        }

        $tech = User::factory()->create(['is_staff' => true, 'is_active' => true]);
        $tech->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $tech->assignRole('technicien');
        $this->actingAs($tech);
        $this->get('/admin/popups')->assertForbidden();
        $this->get('/admin/bouton-whatsapp')->assertForbidden();
    }
}
