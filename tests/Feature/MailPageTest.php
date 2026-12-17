<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MailPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_mail_page_links_to_real_webmail_and_is_not_indexed(): void
    {
        $this->get('/fr/messagerie')->assertOk()
            ->assertSee('https://mail.ovh.net/', false)
            ->assertSee('ssl0.ovh.net')
            ->assertSee('noindex', false)
            ->assertSee('elecinfo_logo-email.png', false)
            ->assertSee('Copier la signature');

        $this->get('/en/webmail')->assertOk()->assertSee('Copy signature');
    }

    public function test_mail_page_is_not_in_sitemap(): void
    {
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('/fr/messagerie')->assertDontSee('/en/webmail');
    }
}
