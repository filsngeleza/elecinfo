<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Route;

class MenuItem extends Model
{
    use HasTranslations;

    protected array $translatable = ['label'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['route_params' => 'array', 'is_visible' => 'boolean'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(MenuItem::class, 'parent_id')->where('is_visible', true)->orderBy('position');
    }

    public function href(): string
    {
        if ($this->route_name) {
            $name = app()->getLocale().'.'.$this->route_name;
            if (Route::has($name)) {
                return route($name, $this->route_params ?? []);
            }
        }
        return $this->url ?: '#';
    }

    public function isActive(): bool
    {
        return $this->route_name && request()->routeIs(app()->getLocale().'.'.$this->route_name.'*');
    }
}
