<?php

namespace App\Social;

use App\Services\SettingsRepository;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Identifiants des réseaux sociaux : le .env du serveur a priorité ; sinon, valeur saisie dans
 * Site web > Réseaux sociaux, enregistrée chiffrée en base (clé APP_KEY). Jamais dans le dépôt.
 */
final class Credentials
{
    /** Champs secrets (chiffrés en base). Les identifiants de page/compte ne sont pas secrets. */
    public const SECRET = ['facebook.page_token', 'instagram.token', 'linkedin.token'];

    public const FIELDS = [
        'facebook.page_id' => 'Identifiant de la page Facebook',
        'facebook.page_token' => 'Jeton d\'accès de la page Facebook',
        'instagram.account_id' => 'Identifiant du compte Instagram professionnel',
        'instagram.token' => 'Jeton Instagram (vide = jeton de la page Facebook)',
        'linkedin.organization_id' => 'Identifiant de la page entreprise LinkedIn',
        'linkedin.token' => 'Jeton d\'accès LinkedIn',
    ];

    public static function get(string $key): ?string
    {
        $env = config('social.'.$key);
        if (filled($env)) {
            return (string) $env;
        }
        $stored = app(SettingsRepository::class)->all()['social.cred.'.$key] ?? null;
        if (! filled($stored)) {
            return $key === 'instagram.token' ? self::get('facebook.page_token') : null;
        }
        if (! in_array($key, self::SECRET, true)) {
            return (string) $stored;
        }
        try {
            return Crypt::decryptString((string) $stored);
        } catch (Throwable) {
            return null;
        }
    }

    /** Défini dans le .env (non modifiable depuis le back-office). */
    public static function fromEnv(string $key): bool
    {
        return filled(config('social.'.$key));
    }

    public static function store(string $key, ?string $value): void
    {
        $value = $value === null ? null : trim($value);
        app(SettingsRepository::class)->set('social.cred.'.$key, ! filled($value) ? null
            : (in_array($key, self::SECRET, true) ? Crypt::encryptString($value) : $value));
    }
}
