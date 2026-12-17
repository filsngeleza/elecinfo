<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Journal des messages sortants (M17) : e-mail, SMS, WhatsApp. */
class OutboundMessage extends Model
{
    public const STATUSES = ['sent' => 'Envoyé', 'failed' => 'Échec', 'skipped' => 'Non envoyé'];

    public const CHANNELS = ['email' => 'E-mail', 'sms' => 'SMS', 'whatsapp' => 'WhatsApp'];

    protected $guarded = ['id'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function related(): MorphTo
    {
        return $this->morphTo();
    }
}
