<?php

namespace App\Models;

use App\Services\SpamFilter;
use Illuminate\Database\Eloquent\Model;

/** Message de contact suspect : aucun prospect ni e-mail tant que l'équipe ne l'a pas remis dans le circuit. */
class BlockedMessage extends Model
{
    /** Durée de conservation avant suppression automatique. */
    public const KEEP_DAYS = 90;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reasons' => 'array'];
    }

    /** @return list<string> */
    public function reasonLabels(): array
    {
        return array_map(fn (string $r) => SpamFilter::REASONS[$r] ?? $r, $this->reasons ?? []);
    }
}
