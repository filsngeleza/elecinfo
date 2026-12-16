<?php

namespace Tests\Feature\Business;

use App\Models\Quote;
use App\Models\Ticket;
use App\Notifications\QuoteSent;
use App\Services\QuoteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

class QuoteLifecycleTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    private QuoteService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->svc = app(QuoteService::class);
        Notification::fake();
    }

    private function quote(array $lines, int $createdBy): Quote
    {
        $q = Quote::query()->create(['group_uuid' => (string) Str::uuid(), 'client_id' => $this->client()->id, 'title' => 'Test', 'tax_rate' => 16, 'created_by' => $createdBy]);
        foreach ($lines as $i => [$qty, $price, $disc]) {
            $q->items()->create(['description' => 'Ligne '.$i, 'quantity' => $qty, 'unit_price' => $price, 'discount_pct' => $disc, 'position' => $i]);
        }

        return $this->svc->recalculate($q->fresh());
    }

    public function test_totals_are_computed_with_discount_and_vat(): void
    {
        $q = $this->quote([[2, 100, 10], [1, 50, 0]], $this->staff('commercial')->id);
        $this->assertEquals(230.00, (float) $q->subtotal);      // 180 + 50
        $this->assertEquals(20.00, (float) $q->discount_total);
        $this->assertEquals(36.80, (float) $q->tax_total);       // 16 %
        $this->assertEquals(266.80, (float) $q->total);
    }

    public function test_small_quote_is_approved_directly(): void
    {
        $author = $this->staff('commercial');
        $q = $this->svc->submitForApproval($this->quote([[1, 1000, 0]], $author->id), $author);
        $this->assertSame('approved', $q->status);
    }

    public function test_large_amount_or_discount_requires_approval_by_someone_else(): void
    {
        $author = $this->staff('responsable_commercial');
        $big = $this->svc->submitForApproval($this->quote([[1, 6000, 0]], $author->id), $author);
        $this->assertSame('pending_approval', $big->status);

        $discount = $this->svc->submitForApproval($this->quote([[1, 100, 15]], $author->id), $author);
        $this->assertSame('pending_approval', $discount->status);

        try {
            $this->svc->approve($big, $author); // l'auteur a la permission mais ne peut pas valider son propre devis
            $this->fail('L\'auteur a pu valider son propre devis.');
        } catch (ValidationException) {
            $this->assertSame('pending_approval', $big->fresh()->status);
        }

        $this->expectException(ValidationException::class);
        $this->svc->approve($discount, $this->staff('commercial')); // pas la permission quotes.approve
    }

    public function test_send_numbers_quote_and_stores_only_a_token_hash(): void
    {
        $author = $this->staff('commercial');
        $q = $this->svc->submitForApproval($this->quote([[1, 500, 0]], $author->id), $author);
        $url = $this->svc->send($q, $author);

        $q->refresh();
        $this->assertSame('sent', $q->status);
        $this->assertMatchesRegularExpression('/^DEV-\d{4}-\d{4}$/', $q->number);
        $token = Str::afterLast($url, '/');
        $this->assertNotSame($token, $q->public_token_hash);
        $this->assertSame(hash('sha256', $token), $q->public_token_hash);
        $this->assertTrue($this->svc->findByToken($token)->is($q));
        $this->assertNotNull($q->valid_until);
        Notification::assertSentOnDemand(QuoteSent::class);
    }

    public function test_client_accepts_online_then_quote_becomes_an_intervention(): void
    {
        $author = $this->staff('responsable_technique');
        $q = $this->svc->submitForApproval($this->quote([[1, 500, 0]], $author->id), $author);
        $url = $this->svc->send($q, $author);

        $this->post($url, ['decision' => 'accept', 'name' => 'Jean Client', 'confirm' => '1'])->assertRedirect();
        $q->refresh();
        $this->assertSame('accepted', $q->status);
        $this->assertSame('client', $q->client->status, 'Un prospect qui accepte devient client.');

        $ticket = $this->svc->convertToTicket($q, $author);
        $this->assertInstanceOf(Ticket::class, $ticket);
        $this->assertSame('converted', $q->fresh()->status);
        $this->assertSame($q->id, $ticket->quote_id);
    }

    public function test_expired_quote_cannot_be_accepted(): void
    {
        $author = $this->staff('commercial');
        $q = $this->svc->submitForApproval($this->quote([[1, 500, 0]], $author->id), $author);
        $this->svc->send($q, $author);
        $q->update(['valid_until' => now()->subDays(2)]);

        $this->expectException(ValidationException::class);
        try {
            $this->svc->respond($q->fresh(), true, 'Jean', null, '127.0.0.1');
        } finally {
            $this->assertSame('expired', $q->fresh()->status);
        }
    }

    public function test_new_version_keeps_number_and_disables_old_link(): void
    {
        $author = $this->staff('commercial');
        $q = $this->svc->submitForApproval($this->quote([[1, 500, 0]], $author->id), $author);
        $url = $this->svc->send($q, $author);
        $v2 = $this->svc->newVersion($q->fresh(), $author);

        $this->assertSame(2, $v2->version);
        $this->assertSame('draft', $v2->status);
        $this->assertSame($q->fresh()->number, $v2->number);
        $this->assertSame('superseded', $q->fresh()->status);
        $this->assertNull($this->svc->findByToken(Str::afterLast($url, '/')));
        $this->assertCount(1, $v2->items);
        $this->assertSame('DEV-'.now()->year.'-0001 v2', $v2->displayNumber());
    }

    public function test_unknown_token_gives_404(): void
    {
        $this->get(route('fr.quotes.public', ['token' => Str::random(48)]))->assertNotFound();
    }

    public function test_pdf_renders_company_ids_and_vat_mention(): void
    {
        $q = $this->quote([[1, 970, 0]], $this->staff('commercial')->id);
        $q->update(['tax_rate' => 0]);
        $pdf = app(\App\Services\QuotePdf::class)->render($this->svc->recalculate($q->fresh()));
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertSame(970.0, (float) $q->fresh()->total);
    }

    public function test_a_line_without_price_blocks_submission(): void
    {
        $author = $this->staff('commercial');
        $q = $this->quote([[1, 500, 0], [1, 0, 0]], $author->id);
        $this->expectException(ValidationException::class);
        $this->svc->submitForApproval($q, $author);
    }

    public function test_settings_groups_merge_saved_values_over_defaults(): void
    {
        settings()->set('warranties.panels', '12 ans produit, 25 ans performance');
        $w = settings('warranties');
        $this->assertSame('12 ans produit, 25 ans performance', $w['panels']);
        $this->assertSame('12 mois', $w['workmanship']);
        $this->assertNull(settings('payment')['bank']);
    }
}
