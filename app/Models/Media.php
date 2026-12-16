<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Media extends Model
{
    use HasTranslations;

    protected $table = 'media';

    protected array $translatable = ['alt'];

    protected $fillable = ['path', 'variants', 'alt', 'mime', 'size', 'width', 'height', 'credit', 'uploaded_by'];

    protected static function booted(): void
    {
        // Supprime aussi les fichiers (original converti et variantes) avec l'enregistrement.
        static::deleted(fn (Media $m) => app(\App\Services\MediaProcessor::class)->delete($m));
    }

    protected function casts(): array
    {
        return ['variants' => 'array'];
    }

    public function url(?int $width = null): string
    {
        $path = $this->path;
        if ($width && ! empty($this->variants)) {
            $best = collect($this->variants)->sortKeys()->first(fn ($p, $w) => (int) $w >= $width) ?? end($this->variants);
            $path = $best ?: $path;
        }
        return Storage::disk('public')->url($path);
    }

    public function srcset(): string
    {
        return collect($this->variants ?? [])->map(fn ($p, $w) => Storage::disk('public')->url($p).' '.$w.'w')->implode(', ');
    }
}
