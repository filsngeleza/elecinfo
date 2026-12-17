<?php

namespace App\Notifications;

use App\Models\Ticket;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Prévient le client d'une visite de maintenance préventive à venir (M11). */
class MaintenanceDue extends Notification
{
    use Queueable;

    public function __construct(public Ticket $ticket)
    {
        // Le gabarit de l'e-mail (bandeau, pied de page) est rendu dans la langue du destinataire.
        $this->locale = $this->ticket->locale ?: 'fr';
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $l = $this->ticket->locale ?: 'fr';
        $t = $this->ticket;

        return (new MailMessage)
            ->subject(__('Maintenance préventive prévue le :date', ['date' => $t->scheduled_at?->timezone(config('elecinfo.timezone'))->format('d/m/Y')], $l).' · ELECINFO')
            ->greeting(__('Bonjour,', [], $l))
            ->line(__('La visite de maintenance préventive de votre équipement « :equipment » est prévue le :date.', ['equipment' => $t->equipmentItem?->name, 'date' => $t->scheduled_at?->timezone(config('elecinfo.timezone'))->format('d/m/Y')], $l))
            ->line(__('Référence : :ref. Nous vous appellerons pour confirmer l\'heure de passage.', ['ref' => $t->reference], $l))
            ->salutation(__('L\'équipe ELECINFO', [], $l));
    }
}
