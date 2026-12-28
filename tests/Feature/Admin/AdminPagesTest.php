<?php

namespace Tests\Feature\Admin;

use App\Models\Client;
use App\Models\Quote;
use App\Models\QuoteRequest;
use App\Models\Ticket;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Chaque écran du back-office s'affiche pour un super administrateur (avec MFA configurée). */
class AdminPagesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(DemoSeeder::class);
        $u = User::factory()->create(['is_staff' => true, 'is_active' => true]);
        $u->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $u->assignRole('super_admin');

        return $u;
    }

    public function test_all_admin_screens_render(): void
    {
        $this->actingAs($this->admin());

        $client = Client::query()->first();
        $urls = [
            '/admin', '/admin/pipeline', '/admin/settings',
            '/admin/clients', '/admin/clients/create', "/admin/clients/{$client->id}", "/admin/clients/{$client->id}/edit",
            '/admin/opportunities', '/admin/opportunities/create', '/admin/crm-tasks', '/admin/crm-tasks/create',
            '/admin/quote-requests', '/admin/quote-requests/create', '/admin/quote-requests/'.QuoteRequest::query()->value('id'),
            '/admin/quotes', '/admin/quotes/create', '/admin/quotes/'.Quote::query()->value('id'), '/admin/quotes/'.Quote::query()->value('id').'/edit',
            '/admin/price-items', '/admin/price-items/create',
            '/admin/tickets', '/admin/tickets/create', '/admin/tickets/'.Ticket::query()->value('id'), '/admin/tickets/'.Ticket::query()->value('id').'/edit',
            '/admin/solar-simulations', '/admin/blocked-messages',
            '/admin/pages', '/admin/pages/create', '/admin/services', '/admin/services/create', '/admin/posts', '/admin/posts/create',
            '/admin/post-categories', '/admin/case-studies', '/admin/case-studies/create', '/admin/partners', '/admin/testimonials',
            '/admin/faqs', '/admin/job-offers', '/admin/products', '/admin/products/create', '/admin/media', '/admin/media/create',
            '/admin/newsletter-subscribers', '/admin/users', '/admin/users/create', '/admin/roles', '/admin/roles/2/edit', '/admin/audit-logs',
        ];
        foreach ($urls as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_client_account_cannot_open_back_office(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $u = User::factory()->create(['is_staff' => false]);
        $u->assignRole('client_particulier');
        $this->actingAs($u)->get('/admin')->assertForbidden();
    }

    public function test_technician_only_sees_permitted_screens(): void
    {
        $this->admin();
        $tech = User::query()->where('email', 'technicien@demo.invalid')->first();
        $this->actingAs($tech);
        $this->get('/admin/tickets')->assertOk();
        $this->get('/admin/clients')->assertForbidden();
        $this->get('/admin/quotes')->assertForbidden();
        $this->get('/admin/users')->assertForbidden();
        $this->get('/admin/settings')->assertForbidden();
    }
}
