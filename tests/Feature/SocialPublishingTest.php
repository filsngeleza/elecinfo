<?php

namespace Tests\Feature;

use App\Filament\Pages\SocialSettings;
use App\Models\CaseStudy;
use App\Models\Media;
use App\Models\Post;
use App\Models\Setting;
use App\Models\SocialPost;
use App\Models\User;
use App\Services\SettingsRepository;
use App\Services\SocialPublisher;
use App\Social\Credentials;
use App\Social\LinkedInPage;
use App\Support\DemoContent;
use Database\Seeders\ContentSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;
use Livewire\Livewire;
use Tests\TestCase;

/** Diffusion automatique des articles et réalisations publiés sur Facebook, Instagram et LinkedIn. */
class SocialPublishingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesAndPermissionsSeeder::class, ContentSeeder::class]);
        config([
            'social.facebook.page_id' => '111', 'social.facebook.page_token' => 'fb-token',
            'social.instagram.account_id' => '222',
            'social.linkedin.organization_id' => '333', 'social.linkedin.token' => 'li-token',
        ]);
        Http::fake([
            'graph.facebook.com/*/111/feed' => Http::response(['id' => '111_999']),
            'graph.facebook.com/*/222/media' => Http::response(['id' => 'container-1']),
            'graph.facebook.com/*/222/media_publish' => Http::response(['id' => 'ig-1']),
            'graph.facebook.com/*/ig-1*' => Http::response(['permalink' => 'https://www.instagram.com/p/abc/']),
            'api.linkedin.com/*' => Http::response([], 201, ['x-restli-id' => 'urn:li:share:42']),
        ]);
    }

    private function article(array $attrs = []): Post
    {
        return Post::query()->create($attrs + [
            'title' => ['fr' => 'Nouvelle centrale solaire', 'en' => 'New solar plant'],
            'slug' => ['fr' => 'nouvelle-centrale', 'en' => 'new-plant'],
            'excerpt' => ['fr' => '<p>Une installation de 10 kWc à Gombe.</p>'],
            'body' => ['fr' => '<p>Texte</p>'],
            'status' => 'published',
        ]);
    }

    private function image(int $w = 1600, int $h = 900): Media
    {
        Storage::fake('public');
        $img = (new ImageManager(Driver::class))->createImage($w, $h)->fill('2e7d32');
        Storage::disk('public')->put('media/photo.webp', (string) $img->encode(new WebpEncoder));

        return Media::query()->create(['path' => 'media/photo.webp', 'variants' => [], 'alt' => ['fr' => 'Photo'], 'mime' => 'image/webp', 'size' => 1]);
    }

    public function test_published_post_is_shared_on_every_linked_network_once(): void
    {
        $post = $this->article(['image_id' => $this->image()->id]);
        $this->assertSame(3, $post->socialPosts()->where('status', 'pending')->count());

        $r = app(SocialPublisher::class)->run();
        $this->assertSame(['sent' => 3, 'failed' => 0, 'skipped' => 0], $r);

        $fb = $post->socialPosts()->where('network', 'facebook')->first();
        $this->assertSame('https://www.facebook.com/111_999', $fb->external_url);
        $this->assertSame('https://www.instagram.com/p/abc/', $post->socialPosts()->where('network', 'instagram')->value('external_url'));
        $this->assertSame('urn:li:share:42', $post->socialPosts()->where('network', 'linkedin')->value('external_id'));

        $url = route('fr.blog.show', 'nouvelle-centrale');
        Http::assertSent(fn (Request $req) => str_ends_with($req->url(), '/111/feed') && $req['link'] === $url
            && str_contains($req['message'], 'Nouvelle centrale solaire') && str_contains($req['message'], 'Une installation de 10 kWc à Gombe.'));
        Http::assertSent(fn (Request $req) => str_ends_with($req->url(), '/222/media') && str_ends_with($req['image_url'], '.jpg') && str_contains($req['caption'], $url));
        Http::assertSent(fn (Request $req) => str_contains($req->url(), 'api.linkedin.com/rest/posts') && $req['author'] === 'urn:li:organization:333'
            && $req['content']['article']['source'] === $url && $req->hasHeader('LinkedIn-Version'));

        // Une modification ultérieure ne republie pas.
        $post->update(['title' => ['fr' => 'Titre corrigé']]);
        $this->assertSame(['sent' => 0, 'failed' => 0, 'skipped' => 0], app(SocialPublisher::class)->run());
        Http::assertSentCount(5);
    }

    public function test_scheduled_post_is_shared_only_once_visible_on_the_site(): void
    {
        $post = $this->article(['publish_at' => now()->addDay()]);
        app(SocialPublisher::class)->run();
        Http::assertNothingSent();
        $this->assertSame(3, $post->socialPosts()->where('status', 'pending')->count());

        $this->travel(25)->hours();
        app(SocialPublisher::class)->run();
        $this->assertSame(2, $post->socialPosts()->where('status', 'sent')->count());
        // Pas d'image : Instagram est ignoré, avec le motif.
        $ig = $post->socialPosts()->where('network', 'instagram')->first();
        $this->assertSame('skipped', $ig->status);
        $this->assertStringContainsString('image', $ig->error);
    }

    public function test_drafts_demo_content_and_opted_out_content_are_never_shared(): void
    {
        $draft = $this->article(['status' => 'draft']);
        $this->assertSame(0, $draft->socialPosts()->count());

        $optOut = $this->article(['slug' => ['fr' => 'prive'], 'share_on_social' => false]);
        $this->assertSame(0, $optOut->socialPosts()->count());

        app(DemoContent::class)->load();
        $this->assertSame(0, SocialPost::query()->whereHasMorph('shareable', [Post::class, CaseStudy::class], fn ($q) => $q->where('is_demo', true))->count());

        // Décocher avant l'heure de publication annule la diffusion prévue.
        $scheduled = $this->article(['slug' => ['fr' => 'plus-tard'], 'publish_at' => now()->addHour()]);
        $scheduled->update(['share_on_social' => false]);
        $this->assertSame(0, $scheduled->socialPosts()->count());

        app(SocialPublisher::class)->run();
        Http::assertNothingSent();
    }

    public function test_nothing_is_planned_without_linked_accounts_or_for_suspended_networks(): void
    {
        config(['social.linkedin.token' => null, 'social.instagram.account_id' => null]);
        app(SettingsRepository::class)->set('social.facebook', false);
        $post = $this->article();
        $this->assertSame(0, $post->socialPosts()->count());
    }

    public function test_case_study_links_to_its_page_and_failures_are_retried_then_kept(): void
    {
        Http::swap(new Factory);
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Session has expired', 'code' => 190]], 400), 'api.linkedin.com/*' => Http::response(['message' => 'Unauthorized'], 401)]);
        config(['social.instagram.account_id' => null]);
        $cs = CaseStudy::query()->create(['kind' => 'projet', 'domain' => 'solaire', 'title' => ['fr' => 'Chantier'], 'slug' => ['fr' => 'chantier'], 'status' => 'published', 'client_consent' => true, 'consent_document_path' => 'x.pdf']);

        $this->assertSame(['sent' => 0, 'failed' => 2, 'skipped' => 0], app(SocialPublisher::class)->run());
        $fb = $cs->socialPosts()->where('network', 'facebook')->first();
        $this->assertStringContainsString('jeton expiré', $fb->error);
        $this->assertStringContainsString('60 jours', $cs->socialPosts()->where('network', 'linkedin')->value('error'));

        // Pas de nouvelle tentative avant 15 minutes, puis 3 tentatives au maximum.
        $this->assertSame(['sent' => 0, 'failed' => 0, 'skipped' => 0], app(SocialPublisher::class)->run());
        foreach ([1, 2, 3] as $i) {
            $this->travel(16)->minutes();
            app(SocialPublisher::class)->run();
        }
        $this->assertSame(3, $fb->fresh()->attempts);

        Http::swap(new Factory);
        Http::fake(['graph.facebook.com/*' => Http::response(['id' => '111_1'])]);
        $this->assertSame('sent', app(SocialPublisher::class)->retry($fb->fresh()));
        Http::assertSent(fn (Request $req) => $req['link'] === route('fr.projects.show', 'chantier'));
    }

    public function test_instagram_receives_a_jpeg_within_accepted_proportions(): void
    {
        $media = $this->image(3000, 800);
        $url = app(SocialPublisher::class)->jpegUrl($media);
        $this->assertStringEndsWith('.jpg', $url);
        $file = collect(Storage::disk('public')->files('social'))->first();
        $img = (new ImageManager(Driver::class))->decodePath(Storage::disk('public')->path($file));
        $this->assertLessThanOrEqual(1.91, $img->width() / $img->height());
        $this->assertSame('image/jpeg', (new \finfo(FILEINFO_MIME_TYPE))->file(Storage::disk('public')->path($file)));
    }

    public function test_linkedin_reserved_characters_are_escaped(): void
    {
        $this->assertSame('Kit \(5 kVA\) \#1 \@ELECINFO', LinkedInPage::escape('Kit (5 kVA) #1 @ELECINFO'));
    }

    public function test_tokens_entered_in_the_back_office_are_encrypted(): void
    {
        config(['social.facebook.page_token' => null, 'social.facebook.page_id' => null]);
        $admin = User::factory()->create(['is_staff' => true, 'is_active' => true]);
        $admin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $admin->assignRole('administrateur');
        $this->actingAs($admin);

        Livewire::test(SocialSettings::class)
            ->fillForm(['cred.facebook_page_id' => '555', 'cred.facebook_page_token' => 'secret-page-token', 'hashtags' => '#ELECINFO Kinshasa, Solaire'])
            ->call('save')->assertHasNoErrors();

        $this->assertSame('secret-page-token', Credentials::get('facebook.page_token'));
        $this->assertSame('secret-page-token', Credentials::get('instagram.token'));
        $this->assertStringNotContainsString('secret-page-token', (string) Setting::query()->where('key', 'social.cred.facebook.page_token')->first()->getRawOriginal('value'));
        $this->assertSame(['ELECINFO', 'Kinshasa', 'Solaire'], app(SocialPublisher::class)->hashtags());

        // Champ vide : le jeton enregistré est conservé.
        Livewire::test(SocialSettings::class)->fillForm(['cred.facebook_page_token' => ''])->call('save');
        $this->assertSame('secret-page-token', Credentials::get('facebook.page_token'));
    }

    public function test_back_office_screens_require_content_permission(): void
    {
        $this->article();
        $editor = User::factory()->create(['is_staff' => true, 'is_active' => true]);
        $editor->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $editor->assignRole('editeur_contenu');
        $this->actingAs($editor);
        $this->get('/admin/reseaux-sociaux')->assertOk()->assertSee('Facebook')->assertDontSee('Comptes reliés');
        $this->get('/admin/social-posts')->assertOk()->assertSee('Nouvelle centrale solaire');
        $this->get('/admin/posts/create')->assertOk()->assertSee('Diffuser automatiquement sur les réseaux sociaux');

        $tech = User::factory()->create(['is_staff' => true, 'is_active' => true]);
        $tech->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $tech->assignRole('technicien');
        $this->actingAs($tech);
        $this->get('/admin/reseaux-sociaux')->assertForbidden();
        $this->get('/admin/social-posts')->assertForbidden();
    }
}
