<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DocumentFolder extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['allowed_roles' => 'array', 'sensitive' => 'boolean'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /** Chemin complet « Parent / Enfant » (profondeur limitée pour éviter une boucle). */
    public function path(): string
    {
        $names = [];
        $f = $this;
        for ($i = 0; $f && $i < 10; $i++) {
            array_unshift($names, $f->name);
            $f = $f->parent;
        }

        return implode(' / ', $names);
    }

    /** Rôles autorisés, en tenant compte des restrictions des dossiers parents (la plus stricte l'emporte). */
    public function effectiveRoles(): ?array
    {
        $roles = null;
        $f = $this;
        for ($i = 0; $f && $i < 10; $i++) {
            if (is_array($f->allowed_roles) && $f->allowed_roles !== []) {
                $roles = $roles === null ? $f->allowed_roles : array_values(array_intersect($roles, $f->allowed_roles));
            }
            $f = $f->parent;
        }

        return $roles;
    }

    public function isSensitive(): bool
    {
        $f = $this;
        for ($i = 0; $f && $i < 10; $i++) {
            if ($f->sensitive) {
                return true;
            }
            $f = $f->parent;
        }

        return false;
    }
}
