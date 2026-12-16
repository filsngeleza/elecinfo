<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedSlug;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\Publishable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobOffer extends Model
{
    use HasLocalizedSlug, HasTranslations, Publishable;

    protected array $translatable = ['slug', 'title', 'body', 'seo_title', 'seo_description'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['closes_on' => 'date'];
    }

    public function image(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'image_id');
    }
}
