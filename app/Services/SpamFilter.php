<?php

namespace App\Services;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Filtre anti-spam du formulaire de contact, sans service externe ni captcha.
 * Un message suspect est mis de côté (BlockedMessage), jamais perdu : un seul indice faible ne suffit pas à le bloquer.
 */
class SpamFilter
{
    public const REASONS = [
        'no_token' => 'Envoyé sans ouvrir la page du formulaire',
        'too_fast' => 'Rempli en moins de 3 secondes',
        'markup' => 'Code de lien (HTML ou BBCode) dans le message',
        'link_in_name' => 'Adresse web dans le nom ou l\'entreprise',
        'many_links' => 'Plusieurs liens dans le message',
        'link' => 'Lien vers un autre site',
        'own_site' => 'Cite l\'adresse de notre propre site',
        'phrases' => 'Formules typiques du spam',
        'script' => 'Texte en alphabet non latin',
    ];

    /** Poids de chaque indice ; le message est mis de côté à partir de THRESHOLD. */
    private const WEIGHTS = [
        'no_token' => 3, 'too_fast' => 3, 'markup' => 3, 'link_in_name' => 3, 'many_links' => 2,
        'link' => 1, 'own_site' => 1, 'phrases' => 2, 'script' => 2,
    ];

    private const THRESHOLD = 3;

    private const MIN_SECONDS = 3;

    /** Formules sans rapport avec nos métiers. « SEO » ou « référencement » seuls n'y sont pas : un client peut en parler. */
    private const PHRASES = [
        'google\'?s? search (index|results)', 'search ?index', 'appear in google', '(first|top) page of google', 'rank(ing)? (higher|on google|#?1)',
        'back ?links?', 'domain authority', 'guest post', 'website traffic', 'seo (services?|agency|packages?|experts?)',
        'première page de google', 'casino', 'viagra', 'cialis', 'payday loan', 'forex', 'bitcoin', 'crypto ?(currency|investment|trading)',
        'make money online', 'gagner de l\'argent en ligne', 'email list', 'web ?design services', 'explainer videos?',
    ];

    private const URL = '~(?:https?://|www\.)[^\s<>"\']+|(?<![@\w.-])(?:[a-z0-9-]+\.)+(?:com|net|org|info|biz|io|co|ru|cn|top|xyz|online|site|shop|store|club|pro|app|dev|link|click|live|me|us|uk|eu|fr|be|cd|in)\b(?:/[^\s<>"\']*)?~iu';

    /** Jeton daté placé dans le formulaire : prouve que la page a été ouverte, et depuis quand. */
    public static function token(): string
    {
        return Crypt::encryptString('contact|'.now()->getTimestamp());
    }

    /** @return list<string> Indices relevés si le message est suspect, tableau vide sinon. */
    public function check(array $data, ?string $token): array
    {
        $found = array_values(array_unique([...$this->tokenSignals($token), ...$this->contentSignals($data)]));
        $score = array_sum(array_map(fn (string $r) => self::WEIGHTS[$r], $found));

        return $score >= self::THRESHOLD ? $found : [];
    }

    private function tokenSignals(?string $token): array
    {
        try {
            $parts = explode('|', Crypt::decryptString((string) $token));
        } catch (DecryptException) {
            return ['no_token'];
        }
        if (count($parts) !== 2 || $parts[0] !== 'contact') {
            return ['no_token'];
        }

        return now()->getTimestamp() - (int) $parts[1] < self::MIN_SECONDS ? ['too_fast'] : [];
    }

    private function contentSignals(array $data): array
    {
        $message = (string) ($data['message'] ?? '');
        $found = [];

        if (preg_match('~<a\s|\[url|\[link~i', $message)) {
            $found[] = 'markup';
        }
        if ($this->links(($data['name'] ?? '').' '.($data['company'] ?? ''))['other'] > 0) {
            $found[] = 'link_in_name';
        }
        $links = $this->links($message);
        if ($links['own'] > 0) {
            $found[] = 'own_site';
        }
        if ($links['other'] > 0) {
            $found[] = $links['other'] > 1 ? 'many_links' : 'link';
        }
        if (preg_match('~\b(?:'.implode('|', self::PHRASES).')\b~iu', str_replace('’', '\'', $message))) {
            $found[] = 'phrases';
        }
        $letters = preg_match_all('/\p{L}/u', $message);
        if ($letters && preg_match_all('/\p{Latin}/u', $message) < $letters / 2) {
            $found[] = 'script';
        }

        return $found;
    }

    /** @return array{own:int, other:int} Nombre de sites différents cités. */
    private function links(string $text): array
    {
        preg_match_all(self::URL, $text, $m);
        $hosts = collect($m[0])
            ->map(fn (string $u) => Str::of($u)->lower()->replaceMatches('~^https?://~', '')->replaceMatches('~^www\.~', '')->before('/')->rtrim('.,;:!?)')->toString())
            ->unique();
        $own = preg_replace('~^www\.~', '', (string) parse_url((string) company('website'), PHP_URL_HOST));
        [$mine, $others] = $hosts->partition(fn (string $h) => $h === $own);

        return ['own' => $mine->count(), 'other' => $others->count()];
    }
}
