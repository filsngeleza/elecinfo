<?php

namespace App\Notifications;

use App\Models\ShopOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** E-mails de la boutique : confirmation, validation interne demandée, paiement reçu, suivi de livraison. */
class ShopOrderNotification extends Notification
{
    use Queueable;

    public function __construct(public ShopOrder $order, public string $kind)
    {
        // Le gabarit de l'e-mail (bandeau, pied de page) est rendu dans la langue du destinataire.
        $this->locale = $this->order->locale ?: 'fr';
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $o = $this->order;
        $l = $o->locale ?: 'fr';
        $total = money((float) $o->total, $o->currency, $l);
        $portal = route($l.'.portal.orders.show', $o);
        $line = match ($this->kind) {
            'approval' => __('Une commande de :buyer (:total) attend votre validation avant d\'être transmise à ELECINFO.', ['buyer' => $o->user?->name, 'total' => $total], $l),
            'confirmed' => __('Nous avons bien reçu votre commande :number d\'un montant de :total. Elle sera préparée dès réception du paiement.', ['number' => $o->number, 'total' => $total], $l),
            'paid' => __('Paiement reçu : votre commande :number est confirmée et sera préparée.', ['number' => $o->number], $l),
            'preparing' => __('Votre commande :number est en préparation.', ['number' => $o->number], $l),
            'shipped' => __('Votre commande :number est en cours de livraison.', ['number' => $o->number], $l),
            'ready' => __('Votre commande :number est prête : vous pouvez la retirer au 41, avenue Baobab, Kalamu.', ['number' => $o->number], $l),
            'delivered' => __('Votre commande :number est livrée. Les certificats de garantie sont disponibles dans votre espace client.', ['number' => $o->number], $l),
            'cancelled' => __('Votre commande :number est annulée.', ['number' => $o->number], $l),
            default => __('Votre commande :number a été mise à jour.', ['number' => $o->number], $l),
        };

        return (new MailMessage)
            ->subject(__('Commande :number', ['number' => $o->number], $l).' · ELECINFO')
            ->greeting(__('Bonjour,', [], $l))
            ->line($line)
            ->action(__('Suivre ma commande', [], $l), $portal)
            ->salutation(__('L\'équipe ELECINFO', [], $l));
    }
}
