<?php

namespace App\Services;

use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Client;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use App\Notifications\CampaignMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Campagnes e-mail ou SMS (M17), réservées aux contacts consentants :
 * - destinataires : abonnés confirmés à la lettre d'information et / ou clients ayant accepté les informations commerciales ;
 * - le consentement est revérifié au moment de chaque envoi (désinscription effective immédiatement) ;
 * - envoi par lots à chaque passage horaire (hébergement mutualisé, pas de file d'attente).
 */
class CampaignService
{
    public function __construct(private MessageService $messages, private LeadService $leads) {}

    /** Destinataires consentants, dédoublonnés par adresse. @return array<string, array{name: ?string, client_id: ?int, newsletter_subscriber_id: ?int}> */
    public function audience(Campaign $c): array
    {
        $out = [];
        if ($c->channel === 'email' && in_array($c->audience, ['newsletter', 'all'], true)) {
            foreach (NewsletterSubscriber::query()->whereNotNull('confirmed_at')->whereNull('unsubscribed_at')->get() as $s) {
                $out[mb_strtolower($s->email)] ??= ['name' => null, 'client_id' => null, 'newsletter_subscriber_id' => $s->id];
            }
        }
        if (in_array($c->audience, ['clients', 'all'], true)) {
            foreach (Client::query()->where('marketing_consent', true)->get() as $cl) {
                $addr = $c->channel === 'email' ? ($cl->email ? mb_strtolower($cl->email) : null) : $this->leads->normalizePhone($cl->phone);
                if ($addr) {
                    $out[$addr] = ['name' => $cl->name, 'client_id' => $cl->id, 'newsletter_subscriber_id' => $out[$addr]['newsletter_subscriber_id'] ?? null];
                }
            }
        }

        return $out;
    }

    public function launch(Campaign $c, User $by): int
    {
        if (! $by->can('campaigns.manage')) {
            throw ValidationException::withMessages(['status' => 'Vous n\'avez pas le droit d\'envoyer une campagne.']);
        }
        if ($c->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'Cette campagne a déjà été lancée.']);
        }
        if ($c->channel === 'email' && blank($c->subject)) {
            throw ValidationException::withMessages(['subject' => 'Indiquez l\'objet de l\'e-mail.']);
        }
        if ($c->channel === 'sms' && ! config('messaging.sms.enabled')) {
            throw ValidationException::withMessages(['channel' => 'Le canal SMS est désactivé : aucun fournisseur n\'est branché.']);
        }
        $audience = $this->audience($c);
        if (! $audience) {
            throw ValidationException::withMessages(['audience' => 'Aucun contact consentant dans cette audience.']);
        }

        return DB::transaction(function () use ($c, $by, $audience) {
            foreach ($audience as $addr => $r) {
                $c->recipients()->create(['address' => $addr, ...$r]);
            }
            $c->update(['status' => 'sending', 'recipients_count' => count($audience), 'launched_by' => $by->id, 'launched_at' => now()]);
            Audit::log('campaign.launched', $c, ['recipients' => count($audience), 'channel' => $c->channel], $by->id);

            return count($audience);
        });
    }

    public function cancel(Campaign $c, User $by): void
    {
        if (! in_array($c->status, ['draft', 'sending'], true)) {
            throw ValidationException::withMessages(['status' => 'Cette campagne est terminée.']);
        }
        $c->recipients()->where('status', 'pending')->update(['status' => 'skipped', 'error' => 'Campagne annulée']);
        $c->update(['status' => 'cancelled', 'finished_at' => now(), 'skipped_count' => $c->recipients()->where('status', 'skipped')->count()]);
        Audit::log('campaign.cancelled', $c, [], $by->id);
    }

    /** Envoie un lot pour chaque campagne en cours. */
    public function sendPending(?int $batch = null): int
    {
        $batch ??= (int) config('messaging.campaign_batch', 100);
        $n = 0;
        foreach (Campaign::query()->where('status', 'sending')->get() as $c) {
            foreach ($c->recipients()->where('status', 'pending')->with(['client', 'subscriber'])->limit($batch)->get() as $r) {
                $this->sendOne($c, $r);
                $n++;
            }
            if (! $c->recipients()->where('status', 'pending')->exists()) {
                $c->update(['status' => 'sent', 'finished_at' => now()]);
            }
            $c->update(['sent_count' => $c->recipients()->where('status', 'sent')->count(), 'skipped_count' => $c->recipients()->whereIn('status', ['skipped', 'failed'])->count()]);
        }

        return $n;
    }

    public function stillConsents(CampaignRecipient $r): bool
    {
        if ($r->client_id && $r->client?->marketing_consent) {
            return true;
        }

        return (bool) ($r->newsletter_subscriber_id && $r->subscriber && $r->subscriber->confirmed_at && ! $r->subscriber->unsubscribed_at);
    }

    public function unsubscribeUrl(CampaignRecipient $r): string
    {
        return URL::signedRoute('marketing.unsubscribe', ['recipient' => $r->id]);
    }

    /** Désinscription immédiate : l'adresse quitte la lettre d'information et les informations commerciales. */
    public function unsubscribe(CampaignRecipient $r): void
    {
        $addr = $r->address;
        DB::transaction(function () use ($r, $addr) {
            NewsletterSubscriber::query()->where('email', $addr)->whereNull('unsubscribed_at')->update(['unsubscribed_at' => now()]);
            $clients = Client::query()->where(fn ($q) => $q->where('email', $addr)->orWhere('id', $r->client_id))->where('marketing_consent', true)->get();
            foreach ($clients as $cl) {
                $cl->update(['marketing_consent' => false]);
                Audit::log('marketing.unsubscribed', $cl, ['campaign' => $r->campaign_id]);
            }
            CampaignRecipient::query()->where('address', $addr)->where('status', 'pending')->update(['status' => 'skipped', 'error' => 'Désinscrit']);
        });
    }

    private function sendOne(Campaign $c, CampaignRecipient $r): void
    {
        if (! $this->stillConsents($r)) {
            $r->update(['status' => 'skipped', 'error' => 'Consentement retiré']);

            return;
        }
        try {
            if ($c->channel === 'email') {
                $ok = $this->messages->mail('campaign', $r->address, $r->client, $c, new CampaignMail($c, $this->unsubscribeUrl($r)), $c->subject);
                if (! $ok) {
                    throw new \RuntimeException('Échec de l\'envoi de l\'e-mail');
                }
            } else {
                if (! config('messaging.sms.enabled')) {
                    $r->update(['status' => 'skipped', 'error' => 'Canal SMS désactivé']);

                    return;
                }
                $this->messages->sms()->send($r->address, $c->body.' '.__('Désinscription : :url', ['url' => $this->unsubscribeUrl($r)], $c->locale), (string) config('messaging.sms.sender'));
            }
            $r->update(['status' => 'sent', 'sent_at' => now()]);
        } catch (Throwable $e) {
            report($e);
            $r->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 190)]);
        }
    }
}
