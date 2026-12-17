<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Relance envoyée pour une facture échue (M17), une par palier (J+1, J+15, J+30…). */
class InvoiceReminder extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }
}
