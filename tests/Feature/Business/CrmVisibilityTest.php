<?php

namespace Tests\Feature\Business;

use App\Filament\Resources\ClientResource;
use App\Filament\Resources\QuoteRequestResource;
use App\Models\QuoteRequest;
use App\Models\Sequence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/** Un commercial ne voit que ses dossiers ; un responsable voit tout (M02). */
class CrmVisibilityTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    public function test_sales_rep_only_sees_own_clients(): void
    {
        $this->seedRoles();
        $rep = $this->staff('commercial');
        $mine = $this->client(['owner_id' => $rep->id]);
        $other = $this->client(['owner_id' => $this->staff('commercial')->id]);

        $this->actingAs($rep);
        $this->assertSame([$mine->id], ClientResource::getEloquentQuery()->pluck('id')->all());
        $this->get('/admin/clients/'.$other->id)->assertNotFound();

        $this->actingAs($this->staff('responsable_commercial'));
        $this->assertEqualsCanonicalizing([$mine->id, $other->id], ClientResource::getEloquentQuery()->pluck('id')->all());
    }

    public function test_new_unassigned_requests_are_visible_to_sales_reps_for_pick_up(): void
    {
        $this->seedRoles();
        $rep = $this->staff('commercial');
        $make = fn (array $a) => QuoteRequest::query()->create(['reference' => Sequence::next('quote_request', 'DMD'), 'client_id' => $this->client()->id, 'domain' => 'solaire', 'description' => 'Besoin', ...$a]);
        $new = $make(['status' => 'new']);
        $assignedToOther = $make(['status' => 'qualified', 'assigned_to' => $this->staff('commercial')->id]);
        $mine = $make(['status' => 'qualified', 'assigned_to' => $rep->id]);

        $this->actingAs($rep);
        $this->assertEqualsCanonicalizing([$new->id, $mine->id], QuoteRequestResource::getEloquentQuery()->pluck('id')->all());
    }

    public function test_sales_rep_cannot_reassign_a_client(): void
    {
        $this->seedRoles();
        $rep = $this->staff('commercial');
        $this->assertFalse($rep->can('crm.assign'));
        $this->assertTrue($this->staff('responsable_commercial')->can('crm.assign'));
    }
}
