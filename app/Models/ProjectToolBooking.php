<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOpenProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class ProjectToolBooking extends Model
{
    use BelongsToOpenProject;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['from_date' => 'date', 'to_date' => 'date'];
    }

    protected static function booted(): void
    {
        // Un équipement réservé n'est pas réservable sur la même période par un autre projet.
        static::saving(function (ProjectToolBooking $b) {
            if ($b->to_date->lt($b->from_date)) {
                throw ValidationException::withMessages(['to_date' => __('La date de fin précède la date de début.')]);
            }
            $conflict = self::query()->where('tool_id', $b->tool_id)->where('project_id', '!=', $b->project_id)
                ->whereDate('from_date', '<=', $b->to_date)->whereDate('to_date', '>=', $b->from_date)
                ->when($b->exists, fn ($q) => $q->whereKeyNot($b->id))->with('project')->first();
            if ($conflict) {
                throw ValidationException::withMessages(['tool_id' => __('Cet équipement est déjà réservé du :from au :to par le projet :code.', [
                    'from' => $conflict->from_date->format('d/m/Y'), 'to' => $conflict->to_date->format('d/m/Y'), 'code' => $conflict->project?->code,
                ])]);
            }
        });
    }

    public function tool(): BelongsTo
    {
        return $this->belongsTo(Tool::class);
    }
}
