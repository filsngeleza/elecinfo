<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Numérotation continue sans trou, verrouillée en transaction (devis, demandes, interventions). */
class Sequence extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    public static function next(string $name, string $prefix, ?int $year = null, int $pad = 4): string
    {
        $year ??= (int) now(config('elecinfo.timezone'))->format('Y');

        return DB::transaction(function () use ($name, $prefix, $year, $pad) {
            $seq = static::query()->where('name', $name)->where('year', $year)->lockForUpdate()->first();
            if (! $seq) {
                static::query()->insertOrIgnore(['name' => $name, 'year' => $year, 'last_value' => 0]);
                $seq = static::query()->where('name', $name)->where('year', $year)->lockForUpdate()->first();
            }
            $seq->increment('last_value');

            return sprintf('%s-%d-%s', $prefix, $year, str_pad((string) $seq->last_value, $pad, '0', STR_PAD_LEFT));
        });
    }
}
