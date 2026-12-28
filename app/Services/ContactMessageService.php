<?php

namespace App\Services;

use App\Http\Controllers\Site\ContactController;
use App\Models\BlockedMessage;
use App\Models\Client;
use App\Models\User;
use App\Notifications\RequestReceived;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/** Messages du formulaire de contact : traitement normal, mise de côté des suspects, remise dans le circuit. */
class ContactMessageService
{
    public function __construct(private LeadService $leads) {}

    /** @param  array{subject:string, name:string, message:string, locale:string, company?:?string, email?:?string, phone?:?string}  $data */
    public function deliver(array $data, ?User $user = null): Client
    {
        $client = $this->leads->findOrCreateClient($data, 'web', $user);
        $this->announce($client, $data);

        return $client;
    }

    /** Ni prospect, ni alerte, ni accusé de réception : l'adresse indiquée par un robot est souvent celle d'un tiers. */
    public function block(array $data, array $reasons, ?string $ip): BlockedMessage
    {
        // Pas de tâche planifiée sur l'hébergement : le ménage se fait à chaque nouveau message suspect.
        BlockedMessage::query()->where('created_at', '<', now()->subDays(BlockedMessage::KEEP_DAYS))->delete();

        return BlockedMessage::query()->create([
            'subject' => $data['subject'],
            'name' => $data['name'],
            'company' => $data['company'] ?? null,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'message' => $data['message'],
            'locale' => $data['locale'],
            'reasons' => $reasons,
            'ip' => $ip,
        ]);
    }

    /** « Ce n'est pas du spam » : le message suit le traitement normal. Null s'il a déjà été traité par un collègue. */
    public function release(BlockedMessage $message): ?Client
    {
        $data = $message->only(['subject', 'name', 'company', 'email', 'phone', 'message', 'locale']);
        $client = DB::transaction(function () use ($message, $data) {
            if (! BlockedMessage::query()->whereKey($message->getKey())->delete()) {
                return null;
            }

            return $this->leads->findOrCreateClient($data);
        });
        if ($client) {
            $this->announce($client, $data);
            Audit::log('contact.released', $client);
        }

        return $client;
    }

    private function announce(Client $client, array $data): void
    {
        $label = ContactController::subjects()[$data['subject']];
        $this->leads->logInteraction($client, 'Message du site : '.$label, $data['message']);
        $this->leads->alertStaff('crm.view_all', 'Nouveau message : '.$label, $client->name.' · '.Str::limit($data['message'], 140), url('/admin/clients/'.$client->id));
        if (! empty($data['email'])) {
            Notification::route('mail', $data['email'])->notify(new RequestReceived('contact', null, $data['locale']));
        }
    }
}
