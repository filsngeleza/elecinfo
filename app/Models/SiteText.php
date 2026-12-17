<?php

namespace App\Models;

use App\Support\SiteTexts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Texte visible du site public, modifiable en français et en anglais depuis l'administration. */
class SiteText extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['in_use' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => SiteTexts::flush());
        static::deleted(fn () => SiteTexts::flush());
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** Texte anglais d'origine (lang/en.json), affiché pour référence. */
    public function originalEn(): string
    {
        return SiteTexts::originalEn($this->key);
    }
}
