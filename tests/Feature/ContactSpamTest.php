<?php

namespace Tests\Feature;

use App\Filament\Resources\BlockedMessageResource\Pages\ListBlockedMessages;
use App\Models\BlockedMessage;
use App\Models\Client;
use App\Models\Interaction;
use App\Models\User;
use App\Notifications\RequestReceived;
use App\Notifications\StaffAlert;
use App\Services\ContactMessageService;
use App\Services\SpamFilter;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/** Filtre anti-spam du formulaire de contact : mise de côté, faux positifs, remise dans le circuit, droits. */
class ContactSpamTest extends TestCase
{
    use CreatesStaff;
    use RefreshDatabase;

    private const INDEX_SPAM = "Greetings\nAdd elecinfo.pro in Google's Search Index and have it appear in Google search results!\nRegister elecinfo.pro now: indexing.example.com";

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        Notification::fake();
    }

    private function send(array $data = [], int $seconds = 20)
    {
        $token = SpamFilter::token();
        $this->travel($seconds)->seconds();

        return $this->post(route('en.contact.store'), [
            'form_token' => $token, 'subject' => 'partenariat', 'name' => 'Ana', 'email' => 'ana@example.test',
            'message' => 'Bonjour, quels sont vos horaires ?', 'privacy' => '1', ...$data,
        ]);
    }

    public function test_search_index_spam_is_set_aside_without_prospect_or_email(): void
    {
        $this->staff('administrateur');
        $this->send(['name' => 'Web Search Index', 'message' => self::INDEX_SPAM])->assertRedirect(route('en.thanks'))->assertSessionHas('thanks');

        $this->assertSame(0, Client::query()->count());
        Notification::assertNothingSent();
        $m = BlockedMessage::query()->sole();
        $this->assertSame(self::INDEX_SPAM, $m->message);
        $this->assertContains('phrases', $m->reasons);
    }

    #[DataProvider('spam')]
    public function test_spam_is_set_aside(array $data): void
    {
        $this->send($data);
        $this->assertSame(1, BlockedMessage::query()->count());
        $this->assertSame(0, Client::query()->count());
    }

    public static function spam(): array
    {
        return [
            'sans jeton' => [['form_token' => null]],
            'jeton falsifié' => [['form_token' => 'abc']],
            'jeton en tableau' => [['form_token' => ['a']]],
            'lien HTML' => [['message' => 'Regardez <a href="https://x.example">ceci</a> maintenant']],
            'BBCode' => [['message' => 'Regardez [url=https://x.example]ceci[/url] maintenant']],
            'lien dans le nom' => [['name' => 'Gagnez sur promo-win.com']],
            'formule et lien' => [['message' => 'We sell backlinks, see https://seo.example/offer']],
            'cyrillique et lien' => [['message' => 'Здравствуйте, посмотрите наш сайт https://x.example']],
        ];
    }

    #[DataProvider('legitimate')]
    public function test_real_customers_are_not_blocked(string $message, array $data = []): void
    {
        $this->send(['message' => $message, ...$data]);
        $this->assertSame(0, BlockedMessage::query()->count());
        $this->assertSame(1, Client::query()->count());
        Notification::assertSentOnDemand(RequestReceived::class);
    }

    public static function legitimate(): array
    {
        return [
            'question simple' => ['Bonjour, combien coûte un kit solaire de 3 kVA pour une maison à Gombe ?'],
            'cite notre site' => ['J\'ai vu vos panneaux sur www.elecinfo.pro, sont-ils disponibles ?'],
            'donne son site' => ['Nous sommes un hôtel à Kinshasa (https://hotel.example.cd) et cherchons un installateur.'],
            'fournisseur avec deux liens' => ['Our catalogue: https://solar.example.com and https://batteries.example.org for your projects.'],
            'parle de référencement' => ['Pouvez-vous créer un site avec un bon référencement SEO pour notre école ?'],
            'e-mails dans le texte' => ['Répondez à jean@societe-test.com ou à achats@groupe-test.cd, merci beaucoup.'],
            'nom avec initiales' => ['Je souhaite un devis pour du câblage réseau.', ['name' => 'J.P. Kabongo', 'company' => 'Ets. Kabongo S.A.R.L.']],
        ];
    }

    public function test_form_filled_too_fast_is_set_aside(): void
    {
        $this->send(seconds: 2);
        $this->assertSame(['too_fast'], BlockedMessage::query()->sole()->reasons);
        $this->send(seconds: 3);
        $this->assertSame(1, Client::query()->count());
    }

    public function test_real_page_carries_a_token_kept_after_a_validation_error(): void
    {
        $html = $this->get(route('fr.contact'))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/name="form_token" value="([^"]+)"/', $html, $m));
        $this->travel(30)->seconds();
        $this->from(route('fr.contact'))->post(route('fr.contact.store'), ['form_token' => $m[1], 'subject' => 'info', 'name' => 'Ana'])->assertSessionHasErrors('message');
        $this->get(route('fr.contact'))->assertSee($m[1], false);
        $this->send(['form_token' => $m[1]], 0);
        $this->assertSame(1, Client::query()->count());
    }

    public function test_only_accounts_with_a_verified_email_skip_the_filter(): void
    {
        $this->actingAs(User::factory()->create(['is_staff' => false]));
        $this->send(['message' => self::INDEX_SPAM], 0);
        $this->assertSame(0, BlockedMessage::query()->count());
        $this->assertSame(1, Client::query()->count());

        $this->actingAs(User::factory()->unverified()->create(['is_staff' => false]));
        $this->send(['message' => self::INDEX_SPAM], 0);
        $this->assertSame(1, BlockedMessage::query()->count());
    }

    public function test_old_blocked_messages_are_purged(): void
    {
        $this->send(['form_token' => null]);
        $this->travel(BlockedMessage::KEEP_DAYS + 1)->days();
        $this->send(['form_token' => null, 'name' => 'Récent']);
        $this->assertSame('Récent', BlockedMessage::query()->sole()->name);
    }

    public function test_staff_can_release_or_delete_a_blocked_message(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->send(['form_token' => null]);
        $this->send(['form_token' => null, 'name' => 'Robot', 'email' => 'robot@example.test']);
        [$good, $bad] = BlockedMessage::query()->orderBy('id')->get()->all();

        $staff = $this->staff('agent_service_client');
        $this->actingAs($staff);
        $this->get('/admin/blocked-messages')->assertOk()->assertSee(SpamFilter::REASONS['no_token']);
        Livewire::test(ListBlockedMessages::class)
            ->callTableAction('release', $good)->assertNotified('Message transmis à l\'équipe')
            ->callTableAction('delete', $bad);

        $this->assertSame(0, BlockedMessage::query()->count());
        $this->assertSame('ana@example.test', Client::query()->sole()->email);
        $this->assertStringContainsString('horaires', Interaction::query()->sole()->body);
        Notification::assertSentTo($staff, StaffAlert::class);
        Notification::assertSentOnDemand(RequestReceived::class, fn ($n) => $n->locale === 'en');

        // Deux collègues sur le même message : un seul traitement.
        $this->assertNull(app(ContactMessageService::class)->release($good));
        $this->assertSame(1, Interaction::query()->count());
    }

    public function test_blocked_messages_follow_permissions(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->send(['form_token' => null]);
        $m = BlockedMessage::query()->sole();

        $this->actingAs($this->staff('technicien'))->get('/admin/blocked-messages')->assertForbidden();

        $this->actingAs($this->staff('comptable')); // consultation du CRM sans modification
        Livewire::test(ListBlockedMessages::class)->assertTableActionHidden('release', $m)->assertTableActionHidden('delete', $m)->assertTableBulkActionHidden('delete');
    }
}
