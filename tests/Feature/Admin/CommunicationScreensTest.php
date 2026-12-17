<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\CampaignResource\Pages\CreateCampaign;
use App\Filament\Resources\CampaignResource\Pages\ViewCampaign;
use App\Filament\Resources\MessageTemplateResource\Pages\EditMessageTemplate;
use App\Models\Campaign;
use App\Models\MessageTemplate;
use App\Models\OutboundMessage;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/** Écrans Communication (M17) : journal, modèles, campagnes, paramètres, consentements dans l'espace client, droits. */
class CommunicationScreensTest extends TestCase
{
    use CreatesStaff;
    use RefreshDatabase;

    public function test_communication_screens_render_and_act(): void
    {
        $this->seedRoles();
        Notification::fake();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $admin = $this->staff('administrateur');
        OutboundMessage::query()->create(['channel' => 'sms', 'event' => 'intervention_received', 'recipient' => '+243816861600', 'body' => 'Test', 'status' => 'skipped', 'error' => 'Canal SMS désactivé']);
        $tpl = MessageTemplate::for('appointment_reminder');

        $this->actingAs($admin);
        $this->get('/admin/outbound-messages')->assertOk()->assertSee('Canal SMS désactivé');
        $this->get('/admin/message-templates')->assertOk()->assertSee('Rappel de rendez-vous');
        $this->get("/admin/message-templates/{$tpl->id}/edit")->assertOk()->assertSee('Canal SMS désactivé sur le serveur');
        Livewire::test(EditMessageTemplate::class, ['record' => $tpl->id])
            ->fillForm(['sms_body.fr' => 'ELECINFO : RDV :reference le :date.', 'whatsapp_template' => 'rappel_rdv', 'whatsapp_params' => ['reference', 'date']])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame(['reference', 'date'], $tpl->fresh()->whatsapp_params);

        // Campagnes : responsable commercial seulement.
        $this->get('/admin/campaigns')->assertForbidden();
        $sales = $this->staff('responsable_commercial');
        $this->actingAs($sales);
        $this->client(['email' => 'oui@example.test', 'marketing_consent' => true]);
        Livewire::test(CreateCampaign::class)->fillForm(['name' => 'Offre', 'channel' => 'email', 'audience' => 'clients', 'locale' => 'fr', 'subject' => 'Offre solaire', 'body' => 'Bonjour'])
            ->call('create')->assertHasNoFormErrors();
        $c = Campaign::query()->sole();
        $this->assertSame($sales->id, $c->created_by);
        $this->get('/admin/campaigns')->assertOk()->assertSee('Offre');
        $this->get("/admin/campaigns/{$c->id}")->assertOk();
        Livewire::test(ViewCampaign::class, ['record' => $c->id])->callAction('launch')->assertNotified('Campagne lancée : l\'envoi se fait par lots.');
        $this->assertSame(1, $c->fresh()->recipients_count);
        $this->get('/admin/outbound-messages')->assertOk(); // journal consultable par le commercial

        // Paramètres : paliers de relance.
        $this->actingAs($this->staff('super_admin'))->get('/admin/settings')->assertOk()->assertSee('Relances des factures échues');

        // Espace client : accord WhatsApp et informations commerciales.
        $client = $this->client(['marketing_consent' => true]);
        $user = User::factory()->create(['is_staff' => false, 'is_active' => true, 'client_id' => $client->id, 'email_verified_at' => now(), 'phone' => '+243816861600']);
        $this->flushSession();
        $this->actingAs($user)->get('/fr/espace-client/profil')->assertOk()->assertSee('par WhatsApp');
        $this->put('/fr/espace-client/profil', ['name' => $user->name, 'phone' => '+243816861600', 'locale' => 'fr', 'whatsapp_opt_in' => '1'])->assertRedirect();
        $client->refresh();
        $this->assertNotNull($client->whatsapp_opt_in_at);
        $this->assertSame('espace client', $client->whatsapp_opt_in_source);
        $this->assertFalse($client->marketing_consent); // case décochée : retrait du consentement
    }
}
