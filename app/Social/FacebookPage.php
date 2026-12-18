<?php

namespace App\Social;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Publication d'un lien sur la page Facebook (API Graph de Meta). Facebook affiche l'image og:image de la page du site. */
class FacebookPage implements SocialNetwork
{
    public function key(): string
    {
        return 'facebook';
    }

    public function label(): string
    {
        return 'Facebook';
    }

    public function configured(): bool
    {
        return filled(Credentials::get('facebook.page_id')) && filled(Credentials::get('facebook.page_token'));
    }

    public function requiresImage(): bool
    {
        return false;
    }

    public function publish(SocialContent $content): array
    {
        $message = trim($content->text."\n\n".$content->hashtagLine());
        $res = Http::asForm()->acceptJson()->timeout(20)->post(
            sprintf('https://graph.facebook.com/%s/%s/feed', config('social.graph_version'), Credentials::get('facebook.page_id')),
            ['message' => $message, 'link' => $content->url, 'access_token' => (string) Credentials::get('facebook.page_token')],
        );
        if (! $res->successful() || ! $res->json('id')) {
            throw new RuntimeException(MetaError::from($res));
        }
        $id = (string) $res->json('id');

        return ['id' => $id, 'url' => 'https://www.facebook.com/'.$id];
    }
}
