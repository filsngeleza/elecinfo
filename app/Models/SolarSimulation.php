<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SolarSimulation extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['inputs' => 'array', 'results' => 'array'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
