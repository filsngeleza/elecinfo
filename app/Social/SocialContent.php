<?php

namespace App\Social;

/** Ce qui est publié sur un réseau : texte, lien vers la page du site et image éventuelle. */
final class SocialContent
{
    /** @param list<string> $hashtags sans le « # » */
    public function __construct(
        public readonly string $title,
        public readonly string $text,
        public readonly string $url,
        public readonly string $description = '',
        public readonly array $hashtags = [],
        public readonly ?string $imageUrl = null,
    ) {}

    public function hashtagLine(): string
    {
        return implode(' ', array_map(fn ($h) => '#'.$h, $this->hashtags));
    }
}
