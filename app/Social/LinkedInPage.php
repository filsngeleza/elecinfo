<?php

namespace App\Social;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Publication d'un lien (carte « article ») sur la page entreprise LinkedIn (API Posts de LinkedIn). */
class LinkedInPage implements SocialNetwork
{
    public function key(): string
    {
        return 'linkedin';
    }

    public function label(): string
    {
        return 'LinkedIn';
    }

    public function configured(): bool
    {
        return filled(Credentials::get('linkedin.organization_id')) && filled(Credentials::get('linkedin.token'));
    }

    public function requiresImage(): bool
    {
        return false;
    }

    public function publish(SocialContent $content): array
    {
        $tags = implode(' ', array_map(fn ($h) => '{hashtag|\#|'.self::escape($h).'}', $content->hashtags));
        $res = Http::withToken((string) Credentials::get('linkedin.token'))->acceptJson()->timeout(20)
            ->withHeaders(['LinkedIn-Version' => (string) config('social.linkedin.version'), 'X-Restli-Protocol-Version' => '2.0.0'])
            ->post('https://api.linkedin.com/rest/posts', [
                'author' => 'urn:li:organization:'.Credentials::get('linkedin.organization_id'),
                'commentary' => trim(self::escape($content->text).($tags ? "\n\n".$tags : '')),
                'visibility' => 'PUBLIC',
                'distribution' => ['feedDistribution' => 'MAIN_FEED', 'targetEntities' => [], 'thirdPartyDistributionChannels' => []],
                'content' => ['article' => ['source' => $content->url, 'title' => mb_substr($content->title, 0, 200), 'description' => mb_substr($content->description, 0, 250)]],
                'lifecycleState' => 'PUBLISHED',
                'isReshareDisabledByAuthor' => false,
            ]);
        $urn = (string) $res->header('x-restli-id');
        if (! $res->successful() || $urn === '') {
            $hint = $res->status() === 401 ? ' (jeton expiré : à renouveler, il dure 60 jours)' : '';
            throw new RuntimeException(mb_substr('HTTP '.$res->status().' : '.($res->json('message') ?? $res->body()).$hint, 0, 480));
        }

        return ['id' => $urn, 'url' => 'https://www.linkedin.com/feed/update/'.$urn];
    }

    /** Caractères réservés du format « little text » de LinkedIn : non échappés, le texte peut être tronqué. */
    public static function escape(string $text): string
    {
        return preg_replace('/([\\\\|{}@\[\]()<>#*_~])/u', '\\\\$1', $text);
    }
}
