<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Interaction;
use App\Models\User;
use App\Notifications\StaffAlert;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Notification;

/**
 * Toute demande web crée ou retrouve un prospect avec sa source et sa date (M02),
 * trace l'interaction et alerte l'équipe concernée (M17 notifications internes).
 */
class LeadService
{
    /**
     * @param  array{name:string, email?:?string, phone?:?string, company?:?string, type?:string, commune?:?string, address?:?string, locale?:string, marketing_consent?:bool}  $data
     */
    /**
     * @param  bool  $matchPhone  false pour un rattachement de compte : seule une adresse e-mail prouvée relie un compte à une fiche existante.
     */
    public function findOrCreateClient(array $data, string $source = 'web', ?User $user = null, bool $matchPhone = true): Client
    {
        if ($user?->client) {
            return $user->client;
        }

        $email = isset($data['email']) ? mb_strtolower(trim($data['email'])) : null;
        $phone = isset($data['phone']) ? $this->normalizePhone($data['phone']) : null;

        $client = null;
        if ($email) {
            $client = Client::query()->where('email', $email)->first();
        }
        if (! $client && $phone && $matchPhone) {
            $client = Client::query()->where('phone', $phone)->first();
        }

        $isCompany = ($data['type'] ?? null) === 'company' || ! empty($data['company']);

        if (! $client) {
            $client = Client::query()->create([
                'type' => $isCompany ? 'company' : 'individual',
                'status' => 'prospect',
                'name' => $isCompany && ! empty($data['company']) ? $data['company'] : $data['name'],
                'email' => $email,
                'phone' => $phone,
                'commune' => $data['commune'] ?? null,
                'address' => $data['address'] ?? null,
                'source' => $source,
                'locale' => $data['locale'] ?? app()->getLocale(),
                'marketing_consent' => (bool) ($data['marketing_consent'] ?? false),
                'marketing_consent_at' => ! empty($data['marketing_consent']) ? now() : null,
            ]);
            if ($isCompany && ! empty($data['company'])) {
                $client->contacts()->create(['name' => $data['name'], 'email' => $email, 'phone' => $phone, 'is_primary' => true]);
            }
        } else {
            $client->fill(array_filter([
                'email' => $client->email ?: $email,
                'phone' => $client->phone ?: $phone,
                'commune' => $client->commune ?: ($data['commune'] ?? null),
            ]))->save();
            if (! empty($data['marketing_consent']) && ! $client->marketing_consent) {
                $client->update(['marketing_consent' => true, 'marketing_consent_at' => now()]);
            }
        }

        return $client;
    }

    public function logInteraction(Client $client, string $subject, ?string $body = null, ?Model $related = null, string $type = 'web_form', ?int $userId = null): Interaction
    {
        return $client->interactions()->create([
            'type' => $type,
            'subject' => $subject,
            'body' => $body,
            'related_type' => $related?->getMorphClass(),
            'related_id' => $related?->getKey(),
            'user_id' => $userId,
            'occurred_at' => now(),
        ]);
    }

    /** Alerte interne aux utilisateurs actifs détenant une permission donnée. */
    public function alertStaff(string $permission, string $title, string $body, ?string $url = null): void
    {
        try {
            $users = User::query()->where('is_staff', true)->where('is_active', true)->permission($permission)->get();
        } catch (\Spatie\Permission\Exceptions\PermissionDoesNotExist) {
            return;
        }
        if ($users->isNotEmpty()) {
            Notification::send($users, new StaffAlert($title, $body, $url));
        }
    }

    public function normalizePhone(?string $phone): ?string
    {
        if (! $phone) {
            return null;
        }
        $digits = preg_replace('/\D+/', '', $phone);
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) === 10 && str_starts_with($digits, '0')) {
            $digits = '243'.substr($digits, 1); // numéro national RDC 0XX XXX XXXX
        }
        if (strlen($digits) === 9) {
            $digits = '243'.$digits;
        }
        return '+'.$digits;
    }
}
