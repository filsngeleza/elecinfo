<?php

namespace App\Social;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Publication d'une photo avec légende sur le compte Instagram professionnel (API Graph de Meta, en deux étapes :
 * création du conteneur puis publication). Instagram exige une image JPEG accessible publiquement ; les liens
 * dans les légendes ne sont pas cliquables, l'adresse de la page est donc écrite en clair.
 */
class InstagramBusiness implements SocialNetwork
{
    public function key(): string
    {
        return 'instagram';
    }

    public function label(): string
    {
        return 'Instagram';
    }

    public function configured(): bool
    {
        return filled(Credentials::get('instagram.account_id')) && filled(Credentials::get('instagram.token'));
    }

    public function requiresImage(): bool
    {
        return true;
    }

    public function publish(SocialContent $content): array
    {
        if (! $content->imageUrl) {
            throw new RuntimeException('Image obligatoire pour Instagram.');
        }
        $base = sprintf('https://graph.facebook.com/%s/%s', config('social.graph_version'), Credentials::get('instagram.account_id'));
        $token = (string) Credentials::get('instagram.token');
        $caption = mb_substr(trim($content->text."\n\n👉 ".$content->url."\n\n".$content->hashtagLine()), 0, 2200);

        $container = Http::asForm()->acceptJson()->timeout(30)->post($base.'/media', ['image_url' => $content->imageUrl, 'caption' => $caption, 'access_token' => $token]);
        if (! $container->successful() || ! $container->json('id')) {
            throw new RuntimeException(MetaError::from($container));
        }

        $published = Http::asForm()->acceptJson()->timeout(30)->post($base.'/media_publish', ['creation_id' => $container->json('id'), 'access_token' => $token]);
        if (! $published->successful() || ! $published->json('id')) {
            throw new RuntimeException(MetaError::from($published));
        }
        $id = (string) $published->json('id');

        $permalink = Http::acceptJson()->timeout(10)->get(sprintf('https://graph.facebook.com/%s/%s', config('social.graph_version'), $id), ['fields' => 'permalink', 'access_token' => $token]);

        return ['id' => $id, 'url' => $permalink->successful() ? $permalink->json('permalink') : null];
    }
}
