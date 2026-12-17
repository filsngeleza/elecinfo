<?php

namespace App\Services;

use App\Messaging\LogSmsGateway;
use App\Messaging\SmsGateway;
use App\Messaging\WhatsAppCloud;
use App\Models\Client;
use App\Models\MessageTemplate;
use App\Models\OutboundMessage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notification;
use RuntimeException;
use Throwable;

/**
 * Envoi des SMS et messages WhatsApp liés aux événements (M17), avec journal de chaque tentative.
 * - SMS : si le modèle de l'événement l'active ; si le canal est désactivé (par défaut), le message est journalisé « non envoyé ».
 * - WhatsApp : seulement avec un modèle approuvé par Meta et l'opt-in enregistré du client.
 * Les e-mails restent envoyés par les notifications Laravel ; ils sont journalisés ici via logEmail().
 */
class MessageService
{
    public function __construct(private LeadService $leads) {}

    public function sms(): SmsGateway
    {
        return match (config('messaging.sms.driver')) {
            'log' => app(LogSmsGateway::class),
            default => throw new RuntimeException('Pilote SMS inconnu : '.config('messaging.sms.driver')),
        };
    }

    /** @param array<string, string|int|float> $params */
    public function notify(string $event, Client $client, array $params, ?Model $related = null, ?string $locale = null): void
    {
        $tpl = MessageTemplate::for($event);
        if (! $tpl) {
            return;
        }
        $locale ??= $client->locale ?: 'fr';
        if ($tpl->sms_enabled && ($phone = $this->leads->normalizePhone($client->phone))) {
            $text = $tpl->smsText($locale, $params);
            if ($text) {
                $this->deliver('sms', $event, $phone, $text, $client, $related, fn () => config('messaging.sms.enabled')
                    ? $this->sms()->send($phone, $text, (string) config('messaging.sms.sender'))
                    : throw new SkippedMessage('Canal SMS désactivé'));
            }
        }
        if ($tpl->whatsapp_enabled && $tpl->whatsapp_template && ($wa = $this->leads->normalizePhone($client->whatsapp ?: $client->phone))) {
            $values = array_map(fn ($k) => (string) ($params[$k] ?? ''), (array) ($tpl->whatsapp_params ?? []));
            $this->deliver('whatsapp', $event, $wa, $tpl->whatsapp_template.' '.json_encode($values, JSON_UNESCAPED_UNICODE), $client, $related, function () use ($tpl, $client, $wa, $locale, $values) {
                if (! $tpl->whatsapp_approved) {
                    throw new SkippedMessage('Modèle WhatsApp non approuvé par Meta');
                }
                if (! $client->whatsapp_opt_in_at) {
                    throw new SkippedMessage('Pas d\'accord (opt-in) WhatsApp du client');
                }
                $wa_ = app(WhatsAppCloud::class);
                if (! $wa_->configured()) {
                    throw new SkippedMessage('Canal WhatsApp désactivé');
                }

                return $wa_->sendTemplate($wa, $tpl->whatsapp_template, $locale, $values);
            });
        }
    }

    public function logEmail(string $event, ?string $email, ?Client $client, ?Model $related, string $subject, ?Throwable $error = null): void
    {
        if (! $email) {
            return;
        }
        OutboundMessage::query()->create([
            'channel' => 'email', 'event' => $event, 'recipient' => $email, 'client_id' => $client?->id, 'related_type' => $related?->getMorphClass(), 'related_id' => $related?->getKey(),
            'body' => mb_substr($subject, 0, 500), 'status' => $error ? 'failed' : 'sent', 'error' => $error ? mb_substr($error->getMessage(), 0, 190) : null,
        ]);
    }

    /** Envoie un e-mail (notification) et le journalise ; une erreur d'envoi ne bloque jamais l'opération métier. */
    public function mail(string $event, ?string $email, ?Client $client, ?Model $related, Notification $notification, string $subject): bool
    {
        if (! $email) {
            return false;
        }
        try {
            \Illuminate\Support\Facades\Notification::route('mail', $email)->notify($notification);
            $this->logEmail($event, $email, $client, $related, $subject);

            return true;
        } catch (Throwable $e) {
            report($e);
            $this->logEmail($event, $email, $client, $related, $subject, $e);

            return false;
        }
    }

    private function deliver(string $channel, string $event, string $to, string $body, ?Client $client, ?Model $related, callable $send): void
    {
        $row = ['channel' => $channel, 'event' => $event, 'recipient' => $to, 'client_id' => $client?->id, 'related_type' => $related?->getMorphClass(), 'related_id' => $related?->getKey(), 'body' => mb_substr($body, 0, 1000)];
        try {
            $ref = $send();
            OutboundMessage::query()->create([...$row, 'status' => 'sent', 'provider_ref' => $ref]);
        } catch (SkippedMessage $e) {
            OutboundMessage::query()->create([...$row, 'status' => 'skipped', 'error' => $e->getMessage()]);
        } catch (Throwable $e) {
            report($e);
            OutboundMessage::query()->create([...$row, 'status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 190)]);
        }
    }
}
