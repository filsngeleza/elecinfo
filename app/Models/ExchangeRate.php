<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Taux de change daté : nombre de CDF pour 1 USD. */
class ExchangeRate extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['rate_date' => 'date', 'rate' => 'decimal:4'];
    }

    /** Taux applicable à une date : le dernier connu à cette date ou avant. */
    public static function rateOn(\DateTimeInterface|string $date, string $currency = 'CDF'): ?float
    {
        $d = $date instanceof \DateTimeInterface ? $date->format('Y-m-d') : $date;
        $rate = static::query()->where('currency', $currency)->whereDate('rate_date', '<=', $d)->orderByDesc('rate_date')->value('rate');

        return $rate === null ? null : (float) $rate;
    }
}
