<?php

namespace App\Notifications;

use App\Models\Invoice;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Relance d'une facture échue (M17), avec le lien de consultation et de paiement. */
class PaymentReminder extends Notification
{
    use Queueable;

    public function __construct(public Invoice $invoice, public int $days, public ?string $link, string $locale = 'fr')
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
        $i = $this->invoice;
        $m = (new MailMessage)
            ->subject(__('Facture :number échue', ['number' => $i->number], $l).' · ELECINFO')
            ->greeting(__('Bonjour,', [], $l))
            ->line(__('Sauf erreur de notre part, la facture :number d\'un montant restant de :amount est échue depuis le :date.', ['number' => $i->number, 'amount' => money((float) $i->balance, $i->currency, $l), 'date' => $i->due_on->format('d/m/Y')], $l))
            ->line(__('Si vous avez déjà réglé, merci de ne pas tenir compte de ce message.', [], $l));
        if ($this->link) {
            $m->action(__('Voir la facture', [], $l), $this->link);
        }

        return $m->line(__('Pour toute question, répondez à ce message ou appelez-nous.', [], $l))->salutation(__('L\'équipe ELECINFO', [], $l));
    }
}
