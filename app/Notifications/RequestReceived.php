<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Accusé de réception envoyé au demandeur (devis, intervention, contact). */
class RequestReceived extends Notification
{
    use Queueable;

    public function __construct(public string $kind, public ?string $reference, string $locale = 'fr')
    {
        $this->locale = $locale; // propriété native de Notification : Laravel localise aussi le gabarit d'e-mail
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $l = $this->locale;
        $subjects = [
            'quote' => __('Votre demande de devis :ref', ['ref' => $this->reference], $l),
            'intervention' => __('Votre demande d\'intervention :ref', ['ref' => $this->reference], $l),
            'contact' => __('Nous avons bien reçu votre message', [], $l),
        ];
        $m = (new MailMessage)
            ->subject($subjects[$this->kind].' · ELECINFO')
            ->greeting(__('Bonjour,', [], $l))
            ->line(__('Merci de votre confiance. Votre demande a bien été enregistrée.', [], $l));
        if ($this->reference) {
            $m->line(__('Référence à rappeler : :ref', ['ref' => $this->reference], $l));
        }
        return $m->line(__('Un membre de l\'équipe vous rappelle sous 24 heures ouvrées.', [], $l))
            ->salutation(__('L\'équipe ELECINFO', [], $l));
    }
}
