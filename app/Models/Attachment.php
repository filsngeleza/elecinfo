<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Attachment extends Model
{
    protected $fillable = ['disk', 'path', 'original_name', 'mime', 'size', 'sha256', 'uploaded_by'];

    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    public function humanSize(): string
    {
        return $this->size >= 1048576 ? round($this->size / 1048576, 1).' Mo' : max(1, round($this->size / 1024)).' Ko';
    }
}
