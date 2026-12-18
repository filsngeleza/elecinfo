<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Diffusion d'un contenu du site sur un réseau social (une ligne par contenu et par réseau). */
class SocialPost extends Model
{
    public const NETWORKS = ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn'];

    public const STATUSES = ['pending' => 'En attente', 'sent' => 'Publié', 'failed' => 'Échec', 'skipped' => 'Non publié'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    public function shareable(): MorphTo
    {
        return $this->morphTo();
    }
}
