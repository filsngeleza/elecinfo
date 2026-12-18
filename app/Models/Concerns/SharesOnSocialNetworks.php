<?php

namespace App\Models\Concerns;

use App\Models\SocialPost;
use App\Services\SocialPublisher;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Contenu diffusé automatiquement sur les réseaux sociaux quand il est publié sur le site
 * (immédiatement, ou à la date de publication programmée).
 */
trait SharesOnSocialNetworks
{
    public static function bootSharesOnSocialNetworks(): void
    {
        static::saved(fn ($model) => app(SocialPublisher::class)->plan($model));
        static::deleted(fn ($model) => $model->socialPosts()->where('status', 'pending')->delete());
    }

    public function initializeSharesOnSocialNetworks(): void
    {
        $this->mergeCasts(['share_on_social' => 'boolean']);
    }

    public function socialPosts(): MorphMany
    {
        return $this->morphMany(SocialPost::class, 'shareable');
    }
}
