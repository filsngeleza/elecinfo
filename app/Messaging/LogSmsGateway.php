<?php

namespace App\Messaging;

use Illuminate\Support\Facades\Log;

/** Pilote de développement : n'envoie rien, écrit le SMS dans le journal de l'application. */
class LogSmsGateway implements SmsGateway
{
    public function send(string $to, string $text, string $sender): string
    {
        Log::info('SMS (pilote log, non envoyé)', ['to' => $to, 'sender' => $sender, 'text' => $text]);

        return 'log-'.bin2hex(random_bytes(6));
    }
}
