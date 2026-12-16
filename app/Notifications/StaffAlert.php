<?php

namespace App\Notifications;

use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Alerte interne : centre de notifications du back-office + e-mail (M17). */
class StaffAlert extends Notification
{
    use Queueable;

    public function __construct(public string $title, public string $body, public ?string $url = null) {}

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $m = (new MailMessage)->subject('[ELECINFO] '.$this->title)->greeting($this->title)->line($this->body);
        return $this->url ? $m->action('Ouvrir dans le back-office', $this->url) : $m;
    }

    /** Format attendu par le centre de notifications de Filament. */
    public function toDatabase(object $notifiable): array
    {
        $n = FilamentNotification::make()->title($this->title)->body($this->body)->icon('heroicon-o-bell-alert')->iconColor('success');
        if ($this->url) {
            $n->actions([Action::make('open')->label('Ouvrir')->url($this->url)->markAsRead()]);
        }
        return $n->getDatabaseMessage();
    }
}
