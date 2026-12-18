<?php

namespace App\Social;

interface SocialNetwork
{
    /** facebook, instagram, linkedin */
    public function key(): string;

    public function label(): string;

    /** Identifiants présents dans le .env. */
    public function configured(): bool;

    /** Instagram n'accepte que des publications avec image. */
    public function requiresImage(): bool;

    /**
     * Publie et renvoie l'identifiant et l'adresse de la publication. Lève une exception en cas d'échec.
     *
     * @return array{id: string, url: ?string}
     */
    public function publish(SocialContent $content): array;
}
