<?php

namespace App\Notifications;

use App\Models\Campaign;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** E-mail de campagne (M17), toujours avec un lien de désinscription immédiate. */
class CampaignMail extends Notification
{
    use Queueable;

    public function __construct(public Campaign $campaign, public string $unsubscribeUrl)
    {
        $this->locale = $campaign->locale;
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $l = $this->locale;
        $m = (new MailMessage)->subject($this->campaign->subject)->greeting(__('Bonjour,', [], $l));
        foreach (preg_split('/\R{2,}/', trim($this->campaign->body)) as $paragraph) {
            $m->line($paragraph);
        }

        return $m->salutation(__('L\'équipe ELECINFO', [], $l))
            ->line(__('Vous recevez ce message car vous avez accepté de recevoir nos informations.', [], $l))
            ->action(__('Se désinscrire', [], $l), $this->unsubscribeUrl)
            ->withSymfonyMessage(fn ($msg) => $msg->getHeaders()->addTextHeader('List-Unsubscribe', '<'.$this->unsubscribeUrl.'>'));
    }
}
