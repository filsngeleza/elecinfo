<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\QuoteRequestResource;
use App\Filament\Resources\QuoteResource;
use App\Filament\Resources\TicketResource;
use App\Filament\Widgets\LatestQuoteRequests;
use App\Filament\Widgets\PerformanceOverview;
use App\Filament\Widgets\PipelineChart;
use App\Filament\Widgets\QuoteRequestsByDomainChart;
use App\Filament\Widgets\QuoteRequestsChart;
use App\Filament\Widgets\SiteVisitsChart;
use App\Filament\Widgets\TicketsByStatusChart;
use App\Filament\Widgets\TrafficSourcesChart;
use App\Filament\Widgets\UpcomingTickets;
use App\Filament\Widgets\WelcomeBanner;
use App\Filament\Widgets\WorkloadOverview;
use App\Models\Quote;
use App\Models\QuoteRequest;
use App\Models\Sequence;
use App\Models\Ticket;
use App\Services\DashboardMetrics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/** Tableau de bord du back-office : indicateurs justes, graphiques et listes limités aux droits de chacun. */
class DashboardTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    private function request(array $attrs = []): QuoteRequest
    {
        return QuoteRequest::query()->create(['reference' => Sequence::next('quote_request', 'DMD'), 'client_id' => $this->client()->id, 'domain' => 'solaire', 'description' => 'Besoin', ...$attrs]);
    }

    private function quote(string $status, ?Carbon $sentAt = null): Quote
    {
        return Quote::query()->create(['group_uuid' => (string) Str::uuid(), 'client_id' => $this->client()->id, 'title' => 'Devis', 'status' => $status, 'sent_at' => $sentAt ?? now()->subDays(10)]);
    }

    private function ticket(array $attrs = []): Ticket
    {
        return Ticket::query()->create(['reference' => 'INT-'.Str::random(6), 'client_id' => $this->client()->id, 'domain' => 'electricite', 'title' => 'Panne', 'description' => 'x', ...$attrs]);
    }

    public function test_quote_conversion_counts_only_quotes_with_an_outcome(): void
    {
        $this->actingAs($this->staff('responsable_commercial'));
        $m = app(DashboardMetrics::class);
        $this->assertNull($m->quoteConversion(QuoteResource::getEloquentQuery()));

        $this->quote('accepted');
        $this->quote('converted');
        $this->quote('refused');
        $this->quote('expired');
        $this->quote('sent');        // pas encore de réponse
        $this->quote('superseded');  // remplacé par une nouvelle version
        $this->quote('refused', now()->subDays(120)); // hors période

        $this->assertSame(50.0, $m->quoteConversion(QuoteResource::getEloquentQuery()));
    }

    public function test_ticket_sla_rate_compares_resolution_with_target_delay(): void
    {
        $this->actingAs($this->staff('responsable_technique'));
        $m = app(DashboardMetrics::class);
        $this->assertNull($m->ticketSla(TicketResource::getEloquentQuery()));

        $this->ticket(['status' => 'resolved', 'due_at' => now()->subDays(2), 'resolved_at' => now()->subDays(3)]);
        $this->ticket(['status' => 'closed', 'due_at' => now()->subDays(5), 'resolved_at' => now()->subDays(5)]);
        $this->ticket(['status' => 'resolved', 'due_at' => now()->subDays(6), 'resolved_at' => now()->subDays(4)]); // en retard
        $this->ticket(['status' => 'resolved', 'due_at' => now()->subDays(60), 'resolved_at' => now()->subDays(50)]); // hors période
        $this->ticket(['status' => 'in_progress', 'due_at' => now()->subDay()]); // pas résolue

        $this->assertSame(66.7, $m->ticketSla(TicketResource::getEloquentQuery()));
    }

    public function test_monthly_and_month_to_date_counts(): void
    {
        $this->travelTo(Carbon::parse('2026-12-16 12:00:00', 'UTC'));
        $this->actingAs($this->staff('responsable_commercial'));
        $this->request(['created_at' => now()]);
        $this->request(['created_at' => now()->subDays(3)]);
        $this->request(['created_at' => Carbon::parse('2026-11-10 08:00:00', 'UTC')]);
        $this->request(['created_at' => Carbon::parse('2026-11-25 08:00:00', 'UTC')]); // après le 16 : hors comparaison
        $this->request(['created_at' => Carbon::parse('2025-06-01 08:00:00', 'UTC')]); // hors des 12 mois

        $m = app(DashboardMetrics::class);
        $monthly = $m->monthly(QuoteRequestResource::getEloquentQuery());
        $this->assertCount(12, $monthly);
        $this->assertSame('2026-01', array_key_first($monthly));
        $this->assertSame(['2026-11' => 2, '2026-12' => 2], array_slice($monthly, -2, 2, true));
        $this->assertSame(['current' => 2, 'previous' => 1], $m->monthToDate(QuoteRequestResource::getEloquentQuery()));
        $this->assertSame(100, DashboardMetrics::trend(2, 1));
        $this->assertNull(DashboardMetrics::trend(3, 0));
    }

    public function test_sales_rep_charts_only_count_their_own_requests(): void
    {
        $rep = $this->staff('commercial');
        $this->request(['status' => 'qualified', 'assigned_to' => $rep->id]);
        $this->request(['status' => 'qualified', 'assigned_to' => $this->staff('commercial')->id]);

        $this->actingAs($rep);
        $this->assertSame(1, array_sum(app(DashboardMetrics::class)->monthly(QuoteRequestResource::getEloquentQuery())));
    }

    public function test_dashboard_renders_every_widget_with_data_for_super_admin(): void
    {
        $admin = $this->staff('super_admin');
        $admin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $this->request();
        $this->ticket(['status' => 'planned', 'due_at' => now()->subHour()]);
        $day = DashboardMetrics::now()->toDateString();
        DB::table('site_stats')->insert([
            ['day' => $day, 'dimension' => 'page', 'value' => '/fr', 'views' => 12, 'entries' => 5],
            ['day' => $day, 'dimension' => 'source', 'value' => 'google.com', 'views' => 0, 'entries' => 5],
        ]);

        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('Voir le site');

        foreach ([WelcomeBanner::class, WorkloadOverview::class, PerformanceOverview::class, SiteVisitsChart::class, TrafficSourcesChart::class,
            QuoteRequestsChart::class, QuoteRequestsByDomainChart::class, PipelineChart::class, TicketsByStatusChart::class] as $widget) {
            Livewire::test($widget)->assertOk();
        }
        Livewire::test(PerformanceOverview::class)->assertSee('Indicateurs clés')->assertSee('Visites du site (30 j)');
        Livewire::test(PipelineChart::class)->assertSee('Pipeline commercial');
        Livewire::test(LatestQuoteRequests::class)->assertOk()->assertSee(QuoteRequest::query()->value('reference'));
        Livewire::test(UpcomingTickets::class)->assertOk()->assertSee('En retard');
    }

    public function test_widgets_follow_permissions(): void
    {
        $this->actingAs($this->staff('technicien'));
        $this->assertTrue(UpcomingTickets::canView());
        $this->assertTrue(TicketsByStatusChart::canView());
        $this->assertFalse(SiteVisitsChart::canView());
        $this->assertFalse(PipelineChart::canView());
        $this->assertFalse(LatestQuoteRequests::canView());
        $this->get('/admin')->assertOk();

        $this->actingAs($this->staff('editeur_contenu'));
        $this->assertTrue(SiteVisitsChart::canView());
        $this->assertFalse(QuoteRequestsChart::canView());
        $this->assertFalse(UpcomingTickets::canView());
        $this->get('/admin')->assertOk();
        Livewire::test(WorkloadOverview::class)->assertSee('Articles en brouillon')->assertDontSee('Demandes de devis nouvelles');
        Livewire::test(PerformanceOverview::class)->assertSee('Visites du site')->assertDontSee('Demandes de devis ce mois');
    }

    public function test_technician_only_sees_own_tickets_on_dashboard(): void
    {
        $tech = $this->staff('technicien');
        $mine = $this->ticket(['status' => 'planned', 'title' => 'Mon intervention']);
        $mine->technicians()->attach($tech->id);
        $other = $this->ticket(['status' => 'planned']);

        $this->actingAs($tech);
        $this->assertSame([$mine->id], UpcomingTickets::query()->pluck('id')->all());
        Livewire::test(UpcomingTickets::class)->assertSee($mine->reference)->assertDontSee($other->reference);
    }
}
