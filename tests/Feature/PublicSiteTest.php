<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Interaction;
use App\Models\NewsletterSubscriber;
use App\Models\Post;
use App\Models\QuoteRequest;
use App\Models\Ticket;
use App\Services\SpamFilter;
use Database\Seeders\ContentSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicSiteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesAndPermissionsSeeder::class, ContentSeeder::class]);
        Notification::fake();
    }

    public function test_every_public_page_renders_in_both_languages(): void
    {
        foreach (['fr', 'en'] as $l) {
            foreach (['home', 'about', 'vision', 'contracts', 'legal', 'privacy', 'terms', 'cookies', 'services.index', 'realisations.index', 'projects.index',
                'shop.index', 'partners', 'blog.index', 'faq', 'careers.index', 'contact', 'quote.create', 'intervention.create', 'simulator', 'login', 'register', 'password.request'] as $name) {
                $this->get(route("$l.$name"))->assertOk()->assertSee('<html lang="'.$l.'"', false);
            }
        }
        $this->get(route('fr.services.show', ['slug' => 'energie-solaire']))->assertOk();
        $this->get(route('en.services.show', ['slug' => 'solar-energy']))->assertOk();
        $this->get('/sitemap.xml')->assertOk()->assertSee('hreflang', false);
        $this->get('/robots.txt')->assertOk()->assertSee('User-agent');
        $this->get('/')->assertRedirect();
    }

    public function test_quote_request_creates_prospect_request_and_alert(): void
    {
        $this->post(route('fr.quote.store'), [
            'domain' => 'solaire', 'answers' => ['building_type' => 'house', 'solar_need' => 'backup'],
            'description' => 'Kit solaire pour délestages, maison de 4 pièces.', 'commune' => 'Kalamu',
            'preferred_contact' => 'phone', 'name' => 'Marie Test', 'phone' => '0816 000 111', 'privacy' => '1',
        ])->assertRedirect(route('fr.thanks'));

        $client = Client::query()->sole();
        $this->assertSame('prospect', $client->status);
        $this->assertSame('+243816000111', $client->phone, 'Numéro normalisé au format international.');
        $qr = QuoteRequest::query()->sole();
        $this->assertMatchesRegularExpression('/^DMD-\d{4}-0001$/', $qr->reference);
        $this->assertSame('backup', $qr->answers['solar_need']);
        $this->assertTrue(Interaction::query()->where('client_id', $client->id)->exists());

        // Même téléphone : pas de doublon dans le CRM.
        $this->post(route('fr.quote.store'), [
            'domain' => 'informatique', 'answers' => ['it_need' => ['network']], 'description' => 'Câblage réseau de 10 postes.',
            'preferred_contact' => 'phone', 'name' => 'Marie Test', 'phone' => '+243 816 000 111', 'privacy' => '1',
        ]);
        $this->assertSame(1, Client::query()->count());
        $this->assertSame(2, QuoteRequest::query()->count());
    }

    public function test_quote_request_validation_and_honeypot(): void
    {
        $this->post(route('fr.quote.store'), ['domain' => 'solaire'])->assertSessionHasErrors(['description', 'name', 'phone', 'privacy', 'answers.building_type']);
        $this->post(route('fr.quote.store'), ['domain' => 'solaire', 'website' => 'http://spam.example'])->assertRedirect();
        $this->assertSame(0, QuoteRequest::query()->count());
    }

    public function test_intervention_request_creates_ticket_with_priority_and_private_files(): void
    {
        Storage::fake('local');
        $this->post(route('fr.intervention.store'), [
            'domain' => 'electricite', 'type' => 'depannage', 'urgency' => 'urgent', 'description' => 'Odeur de brûlé au tableau électrique.',
            'site_address' => '12, avenue Test', 'commune' => 'Gombe', 'name' => 'Paul Test', 'phone' => '+243 970 000 000',
            'preferred_contact' => 'phone', 'privacy' => '1', 'files' => [UploadedFile::fake()->image('tableau.jpg')],
        ])->assertRedirect(route('fr.thanks'));

        $t = Ticket::query()->sole();
        $this->assertSame('urgent', $t->priority);
        $this->assertTrue($t->due_at->lte(now()->addHours(4)->addMinute()));
        $att = $t->attachments()->sole();
        $this->assertStringStartsWith('private/attachments/', $att->path);
        $this->get(route('attachments.show', $att))->assertRedirect(); // invité : connexion requise
    }

    public function test_disguised_executable_upload_is_refused(): void
    {
        Storage::fake('local');
        $fake = UploadedFile::fake()->createWithContent('photo.jpg', "<?php echo 'x';");
        $this->post(route('fr.intervention.store'), [
            'domain' => 'electricite', 'type' => 'depannage', 'urgency' => 'normal', 'description' => 'Prise qui chauffe dans la cuisine.',
            'site_address' => '1, avenue Test', 'commune' => 'Gombe', 'name' => 'Paul', 'phone' => '+243970000000',
            'preferred_contact' => 'phone', 'privacy' => '1', 'files' => [$fake],
        ])->assertSessionHasErrors();
        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_contact_message_is_logged_in_crm(): void
    {
        $token = SpamFilter::token();
        $this->travel(20)->seconds();
        $this->post(route('fr.contact.store'), ['form_token' => $token, 'subject' => 'info', 'name' => 'Ana', 'email' => 'ana@example.test', 'message' => 'Quels sont vos horaires ?', 'privacy' => '1'])
            ->assertRedirect();
        $this->assertSame('ana@example.test', Client::query()->sole()->email);
        $this->assertStringContainsString('horaires', Interaction::query()->sole()->body);
    }

    public function test_simulator_compute_endpoint(): void
    {
        $this->postJson(route('fr.simulator.compute'), [
            'appliances' => [['name' => 'TV', 'watts' => 100, 'qty' => 1, 'hours_day' => 4, 'hours_night' => 4]],
            'autonomy_days' => 1, 'system_voltage' => 24, 'battery_type' => 'lithium',
        ])->assertOk()->assertJsonPath('daily_kwh', 0.8);
        $this->postJson(route('fr.simulator.compute'), ['appliances' => []])->assertUnprocessable();
    }

    public function test_newsletter_double_opt_in(): void
    {
        $this->post(route('fr.newsletter.subscribe'), ['email' => 'lecteur@example.test', 'consent' => '1'])->assertRedirect();
        $sub = NewsletterSubscriber::query()->sole();
        $this->assertNull($sub->confirmed_at);
        $this->get(route('fr.newsletter.confirm', ['token' => $sub->token]));
        $this->assertNotNull($sub->fresh()->confirmed_at);
        $this->get(route('fr.newsletter.unsubscribe', ['token' => $sub->fresh()->token]));
        $this->assertNotNull($sub->fresh()->unsubscribed_at);
    }

    public function test_scheduled_publication_is_evaluated_at_request_time(): void
    {
        $post = Post::query()->create([
            'title' => ['fr' => 'Article programmé'], 'slug' => ['fr' => 'article-programme'], 'body' => ['fr' => '<p>Texte</p>'],
            'status' => 'published', 'publish_at' => now()->addDay(),
        ]);
        $this->get(route('fr.blog.show', ['slug' => 'article-programme']))->assertNotFound();
        $this->travel(25)->hours();
        $this->get(route('fr.blog.show', ['slug' => 'article-programme']))->assertOk()->assertSee('Article programmé');
        $post->update(['unpublish_at' => now()->subMinute()]);
        $this->get(route('fr.blog.show', ['slug' => 'article-programme']))->assertNotFound();
    }

    public function test_case_study_cannot_be_published_without_written_consent(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        \App\Models\CaseStudy::query()->create(['domain' => 'solaire', 'title' => ['fr' => 'Installation'], 'slug' => ['fr' => 'installation'], 'status' => 'published']);
    }

    public function test_security_headers_are_sent(): void
    {
        $this->get(route('fr.home'))->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options');
    }

    public function test_interface_is_translated_and_errors_are_in_french(): void
    {
        $this->get(route('en.quote.create'))->assertOk()->assertSee('Request a quote')->assertDontSee('Demander un devis');
        $this->get(route('fr.quote.create'))->assertOk()->assertSee('Demander un devis');
        $this->from(route('fr.contact'))->post(route('fr.contact.store'), ['subject' => 'info'])->assertSessionHasErrors(['name' => 'Le champ nom est obligatoire.']);
    }
}
