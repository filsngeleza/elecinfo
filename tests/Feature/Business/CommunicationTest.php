<?php

namespace Tests\Feature\Business;

use App\Models\Campaign;
use App\Models\Invoice;
use App\Models\InvoiceReminder;
use App\Models\MessageTemplate;
use App\Models\NewsletterSubscriber;
use App\Models\OutboundMessage;
use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\Ticket;
use App\Notifications\AppointmentReminder;
use App\Notifications\CampaignMail;
use App\Notifications\MilestoneReached;
use App\Notifications\PaymentReminder;
use App\Services\CampaignService;
use App\Services\CommunicationService;
use App\Services\InvoiceService;
use App\Services\MessageService;
use App\Services\SettingsRepository;
use App\Services\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

class CommunicationTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    private CommunicationService $com;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        Notification::fake();
        Http::preventStrayRequests();
        $this->com = app(CommunicationService::class);
        Carbon::setTestNow('2027-05-10 08:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function ticketAt(string $local, array $attrs = []): Ticket
    {
        $t = app(TicketService::class)->create(['client_id' => $this->client($attrs)->id, 'domain' => 'electricite', 'type' => 'depannage', 'priority' => 'normal', 'title' => 'Panne', 'description' => 'x']);
        $t->update(['status' => 'planned', 'scheduled_at' => Carbon::parse($local, config('elecinfo.timezone'))->utc()]);

        return $t->fresh();
    }

    public function test_sms_is_logged_as_not_sent_while_the_channel_is_disabled_and_sent_when_enabled(): void
    {
        $client = $this->client(['phone' => '0816861600', 'locale' => 'fr']);
        $t = Ticket::query()->create(['reference' => 'INT-2027-0099', 'client_id' => $client->id, 'domain' => 'electricite', 'title' => 'x', 'description' => 'x', 'status' => 'new']);
        app(MessageService::class)->notify('intervention_received', $client, ['reference' => 'INT-2027-0099'], $t);

        $m = OutboundMessage::query()->sole();
        $this->assertSame(['sms', '+243816861600', 'skipped', 'Canal SMS désactivé'], [$m->channel, $m->recipient, $m->status, $m->error]);
        $this->assertStringContainsString('votre demande INT-2027-0099 est enregistrée', $m->body);

        config(['messaging.sms.enabled' => true]);
        app(MessageService::class)->notify('intervention_received', $client, ['reference' => 'INT-2027-0099'], $t);
        $this->assertSame('sent', OutboundMessage::query()->latest('id')->first()->status);
    }

    public function test_intervention_request_triggers_the_confirmation_sms(): void
    {
        config(['messaging.sms.enabled' => true]);
        $this->post('/fr/demande-intervention', [
            'name' => 'Client Test', 'phone' => '+243 816 861 600', 'email' => 'c@example.test', 'domain' => 'electricite', 'type' => 'depannage', 'urgency' => 'normal',
            'description' => 'Plus de courant dans le salon depuis ce matin.', 'site_address' => '41, avenue Baobab', 'commune' => 'Kalamu', 'preferred_contact' => 'phone', 'privacy' => '1',
        ])->assertRedirect();
        $sms = OutboundMessage::query()->where('event', 'intervention_received')->sole();
        $this->assertSame(['sms', 'sent'], [$sms->channel, $sms->status]);
    }

    public function test_whatsapp_requires_an_approved_template_and_the_client_opt_in(): void
    {
        config(['messaging.whatsapp' => ['enabled' => true, 'token' => 'test-token', 'phone_number_id' => '123', 'api_version' => 'v21.0']]);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);
        MessageTemplate::for('order_confirmed')->update(['sms_enabled' => false, 'whatsapp_enabled' => true, 'whatsapp_template' => 'order_confirmed', 'whatsapp_params' => ['reference', 'total']]);
        $client = $this->client(['phone' => '+243816861600']);
        $svc = app(MessageService::class);

        $svc->notify('order_confirmed', $client, ['reference' => 'CMD-1', 'total' => '10 USD']);
        $this->assertSame('Modèle WhatsApp non approuvé par Meta', OutboundMessage::query()->latest('id')->first()->error);
        MessageTemplate::for('order_confirmed')->update(['whatsapp_approved' => true]);
        $svc->notify('order_confirmed', $client, ['reference' => 'CMD-1', 'total' => '10 USD']);
        $this->assertSame('Pas d\'accord (opt-in) WhatsApp du client', OutboundMessage::query()->latest('id')->first()->error);
        Http::assertNothingSent();

        $client->update(['whatsapp_opt_in_at' => now(), 'whatsapp_opt_in_source' => 'appel']);
        $svc->notify('order_confirmed', $client, ['reference' => 'CMD-1', 'total' => '10 USD']);
        $last = OutboundMessage::query()->latest('id')->first();
        $this->assertSame(['sent', 'wamid.1'], [$last->status, $last->provider_ref]);
        Http::assertSent(fn ($r) => $r['to'] === '243816861600' && $r['template']['name'] === 'order_confirmed'
            && $r['template']['components'][0]['parameters'][1]['text'] === '10 USD' && $r->hasHeader('Authorization', 'Bearer test-token'));
    }

    public function test_appointment_reminder_goes_out_24_hours_before_once(): void
    {
        $tomorrow = $this->ticketAt('2027-05-11 08:30');
        $later = $this->ticketAt('2027-05-12 10:00');

        $this->assertSame(1, $this->com->appointmentReminders());
        $this->assertSame(0, $this->com->appointmentReminders());
        Notification::assertSentTo(new AnonymousNotifiable, AppointmentReminder::class, fn ($n) => $n->ticket->is($tomorrow));
        $this->assertNotNull($tomorrow->fresh()->reminder_sent_at);
        $this->assertNull($later->fresh()->reminder_sent_at);

        // Rendez-vous déplacé : un nouveau rappel partira.
        $t = $tomorrow->fresh();
        $t->update(['scheduled_at' => Carbon::parse('2027-05-11 07:30', config('elecinfo.timezone'))->utc()]);
        $this->assertNull($t->fresh()->reminder_sent_at);
        $this->assertSame(1, $this->com->appointmentReminders());
    }

    public function test_payment_reminders_follow_the_configured_steps(): void
    {
        $fin = $this->staff('responsable_financier');
        $inv = Invoice::query()->create(['type' => 'final', 'status' => 'draft', 'client_id' => $this->client()->id, 'title' => 'Installation', 'currency' => 'USD']);
        $inv->items()->create(['description' => 'Pose', 'quantity' => 1, 'unit' => 'u', 'unit_price' => 100, 'position' => 1]);
        app(InvoiceService::class)->issue($inv, $fin, '2027-04-09');
        $inv->refresh();
        $this->assertSame('2027-05-09', $inv->due_on->toDateString()); // échue depuis la veille

        $this->assertSame(1, $this->com->paymentReminders());
        $this->assertSame(0, $this->com->paymentReminders()); // J+1 déjà envoyée
        Notification::assertSentTo(new AnonymousNotifiable, PaymentReminder::class, fn ($n) => $n->days === 1 && $n->link !== null);

        Carbon::setTestNow('2027-06-10 08:00:00'); // J+32 : un seul message, le palier J+30
        $this->assertSame(1, $this->com->paymentReminders());
        $this->assertSame([1, 30], $inv->fresh()->id ? InvoiceReminder::query()->where('invoice_id', $inv->id)->orderBy('step')->pluck('step')->all() : []);

        app(SettingsRepository::class)->set('dunning_days', '0');
        $this->assertSame([], $this->com->dunningSteps());
        app(SettingsRepository::class)->set('dunning_days', '3, 10');
        $this->assertSame([3, 10], $this->com->dunningSteps());
    }

    public function test_client_is_notified_when_a_visible_milestone_is_reached(): void
    {
        $project = Project::query()->create(['code' => 'PRJ-7', 'type' => 'photovoltaique', 'title' => 'Centrale', 'client_id' => $this->client()->id]);
        $internal = ProjectMilestone::query()->create(['project_id' => $project->id, 'name' => 'Commande fournisseur', 'due_date' => '2027-05-20']);
        $visible = ProjectMilestone::query()->create(['project_id' => $project->id, 'name' => 'Mise en service', 'due_date' => '2027-05-30', 'visible_to_client' => true]);

        $internal->update(['reached_at' => now()]);
        Notification::assertNothingSent();
        $visible->update(['reached_at' => now()]);
        Notification::assertSentTo(new AnonymousNotifiable, MilestoneReached::class, fn ($n) => $n->milestone->is($visible));
        $this->assertNotNull($visible->fresh()->client_notified_at);
        $visible->fresh()->update(['name' => 'Mise en service (corrigé)']);
        Notification::assertSentToTimes(new AnonymousNotifiable, MilestoneReached::class, 1);
    }

    public function test_campaigns_reach_only_consenting_contacts_and_unsubscribe_is_immediate(): void
    {
        $sales = $this->staff('responsable_commercial');
        NewsletterSubscriber::query()->create(['email' => 'abonne@example.test', 'locale' => 'fr', 'consented_at' => now(), 'confirmed_at' => now(), 'token' => 'a']);
        NewsletterSubscriber::query()->create(['email' => 'nonconfirme@example.test', 'locale' => 'fr', 'consented_at' => now(), 'token' => 'b']);
        $yes = $this->client(['email' => 'oui@example.test', 'marketing_consent' => true]);
        $this->client(['email' => 'non@example.test', 'marketing_consent' => false]);
        $c = Campaign::query()->create(['name' => 'Offre saison sèche', 'channel' => 'email', 'audience' => 'all', 'subject' => 'Offre', 'body' => "Bonjour\n\nOffre spéciale.", 'locale' => 'fr']);
        $svc = app(CampaignService::class);

        try {
            $svc->launch($c, $this->staff('technicien'));
            $this->fail('Lancement sans droit.');
        } catch (ValidationException) {
        }
        $this->assertSame(2, $svc->launch($c, $sales));
        $this->assertEqualsCanonicalizing(['abonne@example.test', 'oui@example.test'], $c->recipients()->pluck('address')->all());

        // Désinscription avant l'envoi : effet immédiat.
        $r = $c->recipients()->where('address', 'oui@example.test')->first();
        $this->get($svc->unsubscribeUrl($r))->assertRedirect();
        $this->assertFalse($yes->fresh()->marketing_consent);
        $this->get($svc->unsubscribeUrl($r).'0')->assertForbidden(); // lien falsifié

        $this->assertSame(1, $svc->sendPending());
        $this->assertSame('sent', $c->fresh()->status);
        $this->assertSame(1, $c->fresh()->sent_count);
        Notification::assertSentTo(new AnonymousNotifiable, CampaignMail::class, fn ($n, $ch, $notifiable) => $notifiable->routes['mail'] === 'abonne@example.test');
        Notification::assertSentToTimes(new AnonymousNotifiable, CampaignMail::class, 1);

        $sms = Campaign::query()->create(['name' => 'SMS', 'channel' => 'sms', 'audience' => 'clients', 'body' => 'Promo', 'locale' => 'fr']);
        $this->expectException(ValidationException::class); // canal SMS désactivé
        $svc->launch($sms, $sales);
    }
}
