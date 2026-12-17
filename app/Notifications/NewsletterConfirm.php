<?php

namespace App\Notifications;

use App\Models\NewsletterSubscriber;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewsletterConfirm extends Notification
{
    use Queueable;

    public function __construct(public NewsletterSubscriber $sub)
    {
        // Le gabarit de l'e-mail (bandeau, pied de page) est rendu dans la langue du destinataire.
        $this->locale = $this->sub->locale ?: 'fr';
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $l = $this->sub->locale ?: 'fr';

        return (new MailMessage)
            ->subject(__('Confirmez votre inscription', [], $l).' · ELECINFO')
            ->line(__('Merci de votre intérêt. Confirmez votre adresse pour recevoir nos conseils (un e-mail par mois au plus).', [], $l))
            ->action(__('Confirmer mon inscription', [], $l), route($l.'.newsletter.confirm', $this->sub->token))
            ->line(__('Si vous n\'êtes pas à l\'origine de cette demande, ignorez ce message.', [], $l));
    }
}
