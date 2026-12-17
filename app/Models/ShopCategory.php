<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedSlug;
use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Catégorie de la boutique (arborescence : catégories et sous-catégories), URL propre par langue. */
class ShopCategory extends Model
{
    use HasLocalizedSlug, HasTranslations;

    protected array $translatable = ['slug', 'name', 'description'];

    protected $guarded = ['id'];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('position');
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class);
    }

    /** Identifiants de la catégorie et de toutes ses sous-catégories. */
    public function descendantIds(): array
    {
        $ids = [$this->id];
        $frontier = [$this->id];
        while ($frontier) {
            $frontier = static::query()->whereIn('parent_id', $frontier)->pluck('id')->all();
            $ids = [...$ids, ...$frontier];
        }

        return $ids;
    }

    public static function options(): array
    {
        $all = static::query()->orderBy('position')->get();
        $out = [];
        $walk = function ($parentId, $depth) use (&$walk, $all, &$out) {
            foreach ($all->where('parent_id', $parentId) as $c) {
                $out[$c->id] = str_repeat('— ', $depth).$c->tr('name', 'fr');
                $walk($c->id, $depth + 1);
            }
        };
        $walk(null, 0);

        return $out;
    }
}
