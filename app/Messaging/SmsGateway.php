<?php

namespace App\Messaging;

/** Fournisseur SMS (M17). Un pilote par fournisseur local, choisi par ELECINFO. */
interface SmsGateway
{
    /** @return string référence du fournisseur */
    public function send(string $to, string $text, string $sender): string;
}
