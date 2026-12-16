<?php

namespace Tests\Feature\Business;

use App\Services\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

class TicketWorkflowTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    private function ticket(string $priority = 'normal')
    {
        return app(TicketService::class)->create([
            'client_id' => $this->client()->id, 'domain' => 'electricite', 'type' => 'depannage', 'priority' => $priority,
            'title' => 'Panne', 'description' => 'Plus de courant au rez-de-chaussée.',
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        Notification::fake();
    }

    public function test_reference_and_target_delay_follow_priority(): void
    {
        $this->travelTo(now()->startOfHour());
        $urgent = $this->ticket('urgent');
        $low = $this->ticket('low');
        $this->assertMatchesRegularExpression('/^INT-\d{4}-0001$/', $urgent->reference);
        $this->assertMatchesRegularExpression('/^INT-\d{4}-0002$/', $low->reference);
        $this->assertTrue($urgent->due_at->equalTo(now()->addHours(4)));
        $this->assertTrue($low->due_at->equalTo(now()->addHours(168)));
        $this->assertSame('new', $urgent->status);
        $this->assertCount(1, $urgent->events);
    }

    public function test_forbidden_transition_is_refused(): void
    {
        $t = $this->ticket();
        $this->expectException(ValidationException::class);
        app(TicketService::class)->transition($t, 'closed');
    }

    public function test_planning_requires_a_date_and_resolution_requires_a_report(): void
    {
        $svc = app(TicketService::class);
        $t = $this->ticket();
        try {
            $svc->transition($t, 'planned');
            $this->fail('Planifiée sans date.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('scheduled_at', $e->errors());
        }
        $t->scheduled_at = now()->addDay();
        $svc->transition($t, 'planned');
        $svc->transition($t, 'in_progress');
        try {
            $svc->transition($t, 'resolved');
            $this->fail('Résolue sans rapport.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('resolution', $e->errors());
        }
        $svc->transition($t, 'resolved', null, 'Disjoncteur remplacé.');
        $svc->transition($t, 'closed');

        $t->refresh();
        $this->assertSame('closed', $t->status);
        $this->assertSame('Disjoncteur remplacé.', $t->resolution);
        $this->assertNotNull($t->resolved_at);
        $this->assertNotNull($t->closed_at);
        $this->assertSame(5, $t->events()->count());
    }

    public function test_overdue_detection(): void
    {
        $t = $this->ticket('urgent');
        $this->travel(5)->hours();
        $this->assertTrue($t->fresh()->isOverdue());
    }

    public function test_technician_sees_only_assigned_interventions_in_back_office(): void
    {
        $mine = $this->ticket();
        $other = $this->ticket();
        $tech = $this->staff('technicien');
        app(TicketService::class)->assign($mine, [$tech->id], $this->staff('responsable_technique'));

        $this->actingAs($tech);
        $ids = \App\Filament\Resources\TicketResource::getEloquentQuery()->pluck('id')->all();
        $this->assertSame([$mine->id], $ids);
        $this->get('/admin/tickets/'.$other->id)->assertNotFound();
        $this->get('/admin/tickets/'.$mine->id)->assertOk();
        $this->get('/admin/tickets/'.$mine->id.'/edit')->assertForbidden();
    }
}
