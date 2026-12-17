<?php

namespace App\Notifications;

use App\Models\Quote;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class QuoteSent extends Notification
{
    use Queueable;

    public function __construct(public Quote $quote, public string $url)
    {
        // Le gabarit de l'e-mail (bandeau, pied de page) est rendu dans la langue du destinataire.
        $this->locale = $this->quote->client?->locale ?: 'fr';
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $l = $this->quote->client->locale ?: 'fr';

        return (new MailMessage)
            ->subject(__('Votre devis :num', ['num' => $this->quote->displayNumber()], $l).' · ELECINFO')
            ->greeting(__('Bonjour,', [], $l))
            ->line(__('Veuillez trouver votre devis « :title » d\'un montant de :total.', ['title' => $this->quote->title, 'total' => money($this->quote->total, $this->quote->currency, $l)], $l))
            ->line(__('Il est valable jusqu\'au :date.', ['date' => $this->quote->valid_until?->format('d/m/Y')], $l))
            ->action(__('Consulter, accepter ou refuser le devis', [], $l), $this->url)
            ->line(__('Ce lien est personnel : ne le transférez pas.', [], $l))
            ->salutation(__('L\'équipe ELECINFO', [], $l));
    }
}
