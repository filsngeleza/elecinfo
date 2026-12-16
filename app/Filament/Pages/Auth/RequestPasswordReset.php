<?php

namespace App\Filament\Pages\Auth;

use Filament\Auth\Pages\PasswordReset\RequestPasswordReset as BaseRequestPasswordReset;
use Filament\Notifications\Notification;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Demande de lien de réinitialisation (back-office).
 * Si le serveur de messagerie refuse l'envoi (identifiants SMTP erronés, panne OVH), l'erreur est journalisée
 * et un message clair s'affiche, au lieu d'une erreur 500.
 */
class RequestPasswordReset extends BaseRequestPasswordReset
{
    public function request(): void
    {
        try {
            parent::request();
        } catch (TransportExceptionInterface $e) {
            report($e);
            Notification::make()
                ->title(__('L\'e-mail n\'a pas pu être envoyé'))
                ->body(__('La messagerie du site est indisponible. Réessayez plus tard ou contactez l\'administrateur.'))
                ->danger()
                ->persistent()
                ->send();
        }
    }
}
