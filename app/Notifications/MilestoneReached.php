<?php

namespace App\Notifications;

use App\Models\ProjectMilestone;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Jalon de projet visible du client atteint (M17). */
class MilestoneReached extends Notification
{
    use Queueable;

    public function __construct(public ProjectMilestone $milestone, string $locale = 'fr')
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
        $p = $this->milestone->project;

        return (new MailMessage)
            ->subject(__('Projet :code : étape atteinte', ['code' => $p->code], $l).' · ELECINFO')
            ->greeting(__('Bonjour,', [], $l))
            ->line(__('Bonne nouvelle : l\'étape « :milestone » de votre projet « :project » est atteinte.', ['milestone' => $this->milestone->name, 'project' => $p->title], $l))
            ->action(__('Suivre dans mon espace client', [], $l), route($l.'.portal.dashboard'))
            ->salutation(__('L\'équipe ELECINFO', [], $l));
    }
}
