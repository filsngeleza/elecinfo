<?php

namespace Tests\Feature;

use App\Models\NewsletterSubscriber;
use App\Notifications\NewsletterConfirm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Tous les e-mails envoyés par ELECINFO portent la charte : logo, couleurs, coordonnées de l'entreprise,
 * et sont rendus entièrement dans la langue du destinataire.
 */
class BrandedEmailsTest extends TestCase
{
    use RefreshDatabase;

    private function send(string $locale): string
    {
        config(['mail.default' => 'array']);
        $sub = NewsletterSubscriber::create(['email' => "abonne-{$locale}@example.com", 'locale' => $locale, 'consented_at' => now(), 'token' => Str::random(40)]);
        Notification::route('mail', $sub->email)->notify(new NewsletterConfirm($sub));
        $messages = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);

        return $messages[0]->getOriginalMessage()->getHtmlBody();
    }

    public function test_email_porte_la_charte_et_les_coordonnees(): void
    {
        $html = $this->send('fr');

        $this->assertStringContainsString('/brand/elecinfo_logo-email.png', $html);
        $this->assertStringContainsString('#1A8C44', $html);   // filet vert énergie
        $this->assertStringContainsString('#0B5E33', $html);   // bouton vert profond
        $this->assertStringContainsString('#EEF2EF', $html);   // fond gris brume
        $this->assertStringContainsString(e(company('address')), $html);
        $this->assertStringContainsString('+243 816 861 600', $html);
        $this->assertStringContainsString('contact@elecinfo.pro', $html);
        $this->assertStringContainsString('RCCM', $html);
        $this->assertStringContainsString('Cordialement', $html);
        $this->assertStringContainsString('ne fonctionne pas, copiez ce lien', $html);
        $this->assertStringNotContainsString('Laravel', $html);
        $this->assertStringNotContainsString('All rights reserved', $html);
        $this->assertStringNotContainsString('having trouble clicking', $html);
    }

    public function test_email_en_anglais_entierement_traduit(): void
    {
        $html = $this->send('en');

        $this->assertStringContainsString('Energy that works', $html);
        $this->assertStringContainsString('DR Congo', $html);
        $this->assertStringContainsString('Kind regards', $html);
        $this->assertStringContainsString('copy this link into your browser', $html);
        $this->assertStringNotContainsString('Cordialement', $html);
    }

    public function test_logo_des_emails_present(): void
    {
        $this->assertFileExists(public_path('brand/elecinfo_logo-email.png'));
    }
}
