<?php

namespace App\Services;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Alerte par e-mail quand une erreur survient en production (envoi synchrone, pas de file d'attente sur OVH Pro).
 * Limites : une alerte par erreur identique et par heure, dix alertes par heure au total.
 * Le compteur est gardé dans le cache fichier, pour que l'alerte parte même si la base de données est en panne.
 */
class ErrorAlert
{
    public const MAX_PER_HOUR = 10;

    public function notify(Throwable $e): void
    {
        $to = config('elecinfo.alerts.email');
        if (! $to || ! app()->isProduction() || config('mail.default') === 'log') {
            return;
        }

        try {
            $cache = Cache::store(config('elecinfo.alerts.cache_store', 'file'));
            $fingerprint = 'error-alert:'.md5(get_class($e).'|'.$e->getFile().'|'.$e->getLine());
            if (! $cache->add($fingerprint, 1, 3600)) {
                return;
            }
            $hourKey = 'error-alert:count:'.now()->format('YmdH');
            $cache->add($hourKey, 0, 3700);
            if ($cache->increment($hourKey) > self::MAX_PER_HOUR) {
                return;
            }

            $request = app()->runningInConsole() ? null : request();
            $body = implode("\n", array_filter([
                'Une erreur est survenue sur '.config('app.url').'.',
                '',
                'Erreur : '.get_class($e),
                'Message : '.Str::limit($e->getMessage(), 500),
                'Fichier : '.str_replace(base_path().'/', '', $e->getFile()).':'.$e->getLine(),
                $request ? 'Adresse : '.$request->method().' '.Str::limit($request->fullUrl(), 300) : 'Contexte : commande artisan',
                'Date : '.now()->timezone(config('elecinfo.timezone'))->format('d/m/Y H:i:s').' (heure de Kinshasa)',
                config('app.release') ? 'Version : '.config('app.release') : null,
                '',
                'Détails et dernières erreurs : '.rtrim(config('app.url'), '/').'/admin/sante-du-site',
                'Une même erreur ne déclenche qu\'une alerte par heure.',
            ], fn ($l) => $l !== null));

            $subject = '[ELECINFO] Erreur sur le site : '.Str::limit(class_basename($e).' '.$e->getMessage(), 90);
            try {
                // E-mail habillé à la charte ; si le gabarit ne peut pas être rendu (base de données en panne), texte brut.
                $html = (string) (new MailMessage)->greeting('Erreur sur le site')->lines(explode("\n", $body))
                    ->salutation('ELECINFO · alerte automatique')->render();
                Mail::html($html, fn ($m) => $m->to($to)->subject($subject));
            } catch (Throwable) {
                Mail::raw($body, fn ($m) => $m->to($to)->subject($subject));
            }
        } catch (Throwable) {
            // Une alerte qui échoue ne doit jamais masquer l'erreur d'origine.
        }
    }
}
