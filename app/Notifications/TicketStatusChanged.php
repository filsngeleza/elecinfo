<?php

namespace App\Notifications;

use App\Models\Ticket;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TicketStatusChanged extends Notification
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
        $lines = [
            'planned' => __('Votre intervention est planifiée le :date.', ['date' => $t->scheduled_at?->timezone(config('elecinfo.timezone'))->format('d/m/Y H:i')], $l),
            'en_route' => __('Notre technicien est en route.', [], $l),
            'resolved' => __('Notre technicien a terminé l\'intervention.', [], $l),
            'closed' => __('Votre intervention est clôturée. Merci de votre confiance.', [], $l),
        ];

        return (new MailMessage)
            ->subject(__('Intervention :ref', ['ref' => $t->reference], $l).' · ELECINFO')
            ->greeting(__('Bonjour,', [], $l))
            ->line($lines[$t->status] ?? '')
            ->salutation(__('L\'équipe ELECINFO', [], $l));
    }
}
