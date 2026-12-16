<?php

namespace Tests\Feature\Business;

use App\Models\AuditLog;
use App\Models\ClientSite;
use App\Models\Document;
use App\Models\DocumentFolder;
use App\Models\User;
use App\Services\DocumentService;
use App\Services\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/** Gestion documentaire (M16) : versions, verrouillage, recherche, droits d'accès et journal. */
class DocumentManagementTest extends TestCase
{
    use CreatesStaff;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seedRoles();
    }

    private function pdf(string $name = 'plan.pdf', string $body = 'contenu'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n% {$body}\n%%EOF");
    }

    private function doc(array $attrs = [], ?User $by = null): Document
    {
        return app(DocumentService::class)->create(['title' => 'Schéma unifilaire', 'category' => 'schema', ...$attrs], $this->pdf(), $by);
    }

    public function test_versions_are_kept_and_immutable(): void
    {
        $by = $this->staff('responsable_technique');
        $doc = $this->doc([], $by);
        $this->assertSame(1, $doc->current_version);

        $v2 = app(DocumentService::class)->addVersion($doc, $this->pdf('plan-v2.pdf', 'v2'), $by, 'Ajout du parafoudre');
        $this->assertSame(2, $v2->version);
        $this->assertSame(2, $doc->refresh()->current_version);
        $this->assertCount(2, $doc->versions);
        $v1 = $doc->versions->firstWhere('version', 1);
        Storage::disk('local')->assertExists($v1->path);

        $this->actingAs($by)->get(route('documents.download', [$doc, $v1]))->assertOk();

        $this->expectException(\LogicException::class);
        $v1->update(['note' => 'modifiée']);
    }

    public function test_locked_document_cannot_get_new_version_or_be_deleted(): void
    {
        $by = $this->staff('chef_projet');
        $doc = $this->doc(['category' => 'pv', 'title' => 'PV de réception provisoire'], $by);
        app(DocumentService::class)->lock($doc, $by);

        try {
            app(DocumentService::class)->addVersion($doc->refresh(), $this->pdf(), $by);
            $this->fail('Une nouvelle version a été acceptée sur un document verrouillé.');
        } catch (ValidationException) {
        }
        $this->expectException(ValidationException::class);
        app(DocumentService::class)->delete($doc, $by);
    }

    public function test_file_type_is_checked_on_content(): void
    {
        $this->expectException(ValidationException::class);
        app(DocumentService::class)->create(['title' => 'Faux PDF', 'category' => 'autre'], UploadedFile::fake()->createWithContent('faux.pdf', '<?php echo 1;'));
    }

    public function test_search_by_title_and_tags(): void
    {
        $this->doc(['title' => 'Fiche onduleur Growatt', 'category' => 'fiche_technique', 'tags' => ['Onduleur', '5 kVA']]);
        $this->doc(['title' => 'Plan tableau général', 'category' => 'plan_electrique', 'tags' => ['TGBT']]);

        $this->assertSame(['Fiche onduleur Growatt'], Document::query()->search('growatt')->pluck('title')->all());
        $this->assertSame(['Plan tableau général'], Document::query()->search('tgbt')->pluck('title')->all());
        $this->assertSame(['Fiche onduleur Growatt'], Document::query()->search('5 KVA')->pluck('title')->all());
    }

    public function test_contracts_require_permission_and_denials_are_logged(): void
    {
        $contract = $this->doc(['title' => 'Contrat de maintenance', 'category' => 'contrat']);
        $commercial = $this->staff('commercial');
        $financier = $this->staff('responsable_financier');

        $this->actingAs($commercial)->get(route('documents.download', $contract))->assertForbidden();
        $this->assertTrue(AuditLog::query()->where('event', 'document.denied')->where('user_id', $commercial->id)->exists());

        $this->actingAs($financier)->get(route('documents.download', $contract))->assertOk();
        $this->assertTrue(AuditLog::query()->where('event', 'document.view')->where('user_id', $financier->id)->exists());
    }

    public function test_folder_roles_apply_to_subfolders(): void
    {
        $root = DocumentFolder::query()->create(['name' => 'Direction', 'allowed_roles' => ['responsable_financier', 'directeur_general']]);
        $child = DocumentFolder::query()->create(['name' => 'Banque', 'parent_id' => $root->id]);
        $doc = $this->doc(['title' => 'Relevé', 'category' => 'rapport', 'document_folder_id' => $child->id]);

        $this->actingAs($this->staff('chef_projet'))->get(route('documents.download', $doc))->assertForbidden();
        $this->actingAs($this->staff('responsable_financier'))->get(route('documents.download', $doc))->assertOk();
    }

    public function test_technician_sees_technical_documents_of_assigned_sites_only(): void
    {
        $client = $this->client();
        $site = ClientSite::query()->create(['client_id' => $client->id, 'name' => 'Villa Kalamu', 'address' => '41, avenue Baobab']);
        $plan = $this->doc(['title' => 'Plan électrique villa', 'category' => 'plan_electrique', 'client_id' => $client->id, 'documentable_type' => $site->getMorphClass(), 'documentable_id' => $site->id]);
        $assigned = $this->staff('technicien');
        $other = $this->staff('technicien');
        $boss = $this->staff('responsable_technique');

        $ticket = app(TicketService::class)->create(['client_id' => $client->id, 'client_site_id' => $site->id, 'title' => 'Contrôle', 'domain' => 'electricite', 'type' => 'preventive', 'description' => 'Visite'], $boss);
        app(TicketService::class)->assign($ticket, [$assigned->id], $boss);

        $this->actingAs($assigned)->get(route('documents.download', $plan))->assertOk();
        $this->actingAs($other)->get(route('documents.download', $plan))->assertForbidden();
    }

    public function test_client_sees_only_own_shared_documents(): void
    {
        $client = $this->client();
        $otherClient = $this->client();
        $user = User::factory()->create(['client_id' => $client->id, 'is_staff' => false]);
        $cert = $this->doc(['title' => 'Certificat de garantie', 'category' => 'certificat', 'client_id' => $client->id, 'visible_to_client' => true]);
        $notShared = $this->doc(['title' => 'Rapport interne', 'category' => 'rapport', 'client_id' => $client->id]);
        $foreign = $this->doc(['title' => 'Certificat autre client', 'category' => 'certificat', 'client_id' => $otherClient->id, 'visible_to_client' => true]);
        $contract = $this->doc(['title' => 'Contrat', 'category' => 'contrat', 'client_id' => $client->id, 'visible_to_client' => true]);

        $this->assertFalse($contract->visible_to_client, 'Un contrat ne doit pas pouvoir être partagé dans l\'espace client.');
        $this->actingAs($user)->get(route('documents.download', $cert))->assertOk();
        $this->actingAs($user)->get(route('documents.download', $notShared))->assertForbidden();
        $this->actingAs($user)->get(route('documents.download', $foreign))->assertForbidden();
    }

    public function test_permissions_command_adds_new_permissions_without_removing_custom_ones(): void
    {
        $role = Role::findByName('commercial');
        $role->revokePermissionTo('documents.view');
        $role->givePermissionTo('newsletter.view'); // ajustement fait dans l'administration
        Permission::findByName('documents.admin')->delete();

        $this->artisan('elecinfo:permissions')->assertSuccessful();

        $role->refresh();
        $this->assertTrue($role->hasPermissionTo('newsletter.view'));
        $this->assertFalse($role->hasPermissionTo('documents.view'), 'Une permission existante retirée à la main ne doit pas revenir.');
        $this->assertTrue(Role::findByName('responsable_financier')->hasPermissionTo('documents.admin'));
    }
}
