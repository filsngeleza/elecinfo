<?php

namespace App\Notifications;

use App\Models\Ticket;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Rappel envoyé au client la veille d'une intervention (M17). */
class AppointmentReminder extends Notification
{
    use Queueable;

    public function __construct(public Ticket $ticket, string $locale = 'fr')
    {
        $this->locale = $locale;
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $l = $this->locale;
        $at = $this->ticket->scheduled_at->timezone(config('elecinfo.timezone'));

        return (new MailMessage)
            ->subject(__('Rappel : intervention ELECINFO le :date', ['date' => $at->format('d/m/Y')], $l))
            ->greeting(__('Bonjour,', [], $l))
            ->line(__('Nous vous rappelons l\'intervention :ref prévue le :date à :time.', ['ref' => $this->ticket->reference, 'date' => $at->format('d/m/Y'), 'time' => $at->format('H:i')], $l))
            ->when($this->ticket->site_address, fn ($m) => $m->line(__('Adresse : :address', ['address' => trim($this->ticket->site_address.', '.$this->ticket->commune, ', ')], $l)))
            ->line(__('En cas d\'empêchement, prévenez-nous en répondant à ce message ou par téléphone.', [], $l))
            ->salutation(__('L\'équipe ELECINFO', [], $l));
    }
}
