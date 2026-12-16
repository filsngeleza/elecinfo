<?php

namespace Tests\Feature\Admin;

use App\Models\Document;
use App\Models\DocumentFolder;
use App\Services\DocumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/** Écrans de la gestion documentaire (M16) et filtrage de la liste selon les droits. */
class DocumentScreensTest extends TestCase
{
    use CreatesStaff;
    use RefreshDatabase;

    private function makeDoc(array $attrs): Document
    {
        return app(DocumentService::class)->create($attrs, UploadedFile::fake()->createWithContent('f.pdf', "%PDF-1.4\n%%EOF"));
    }

    public function test_document_screens_render_and_list_hides_forbidden_documents(): void
    {
        Storage::fake('local');
        $this->seedRoles();
        $folder = DocumentFolder::query()->create(['name' => 'Projets']);
        $plan = $this->makeDoc(['title' => 'Plan TGBT', 'category' => 'plan_electrique', 'document_folder_id' => $folder->id]);
        $this->makeDoc(['title' => 'Statuts de la société', 'category' => 'administratif']);

        $admin = $this->staff('super_admin');
        $admin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $this->actingAs($admin);
        foreach (['/admin/documents', '/admin/documents/create', "/admin/documents/{$plan->id}", "/admin/documents/{$plan->id}/edit", '/admin/document-folders', '/admin/document-folders/create', "/admin/document-folders/{$folder->id}/edit"] as $url) {
            $this->get($url)->assertOk();
        }

        $this->actingAs($this->staff('chef_projet'));
        $this->get('/admin/documents')->assertOk()->assertSee('Plan TGBT')->assertDontSee('Statuts de la société');
        $this->get('/admin/document-folders')->assertOk();

        $this->actingAs($this->staff('technicien'));
        $this->get('/admin/documents')->assertForbidden();
    }
}
