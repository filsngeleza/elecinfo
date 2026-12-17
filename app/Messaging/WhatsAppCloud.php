<?php

namespace App\Messaging;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * WhatsApp Business via l'API Cloud officielle de Meta. Seuls les messages modèles (templates) approuvés par Meta
 * sont envoyés à l'initiative d'ELECINFO. Jeton et identifiant du numéro : .env uniquement.
 */
class WhatsAppCloud
{
    public function configured(): bool
    {
        return config('messaging.whatsapp.enabled') && filled(config('messaging.whatsapp.token')) && filled(config('messaging.whatsapp.phone_number_id'));
    }

    /** @param list<string> $params variables {{1}}, {{2}}… du corps du modèle */
    public function sendTemplate(string $to, string $template, string $language, array $params): string
    {
        $url = sprintf('https://graph.facebook.com/%s/%s/messages', config('messaging.whatsapp.api_version'), config('messaging.whatsapp.phone_number_id'));
        $payload = [
            'messaging_product' => 'whatsapp', 'to' => ltrim($to, '+'), 'type' => 'template',
            'template' => ['name' => $template, 'language' => ['code' => $language],
                'components' => $params ? [['type' => 'body', 'parameters' => array_map(fn ($p) => ['type' => 'text', 'text' => (string) $p], $params)]] : []],
        ];
        $res = Http::withToken((string) config('messaging.whatsapp.token'))->acceptJson()->timeout(15)->post($url, $payload);
        if (! $res->successful()) {
            throw new RuntimeException('WhatsApp '.$res->status().' : '.mb_substr((string) ($res->json('error.message') ?? $res->body()), 0, 150));
        }

        return (string) $res->json('messages.0.id');
    }
}
