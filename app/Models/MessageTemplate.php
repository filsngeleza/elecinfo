<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Modèle de message par événement (M17) : texte SMS par langue, modèle WhatsApp approuvé chez Meta. */
class MessageTemplate extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['sms_body' => 'array', 'whatsapp_params' => 'array', 'sms_enabled' => 'boolean', 'whatsapp_approved' => 'boolean', 'whatsapp_enabled' => 'boolean'];
    }

    public static function for(string $event): ?self
    {
        return static::query()->where('event', $event)->first();
    }

    public function smsText(string $locale, array $params): ?string
    {
        $body = $this->sms_body[$locale] ?? $this->sms_body['fr'] ?? null;
        if (! $body) {
            return null;
        }
        uksort($params, fn ($a, $b) => strlen($b) <=> strlen($a)); // :reference avant :ref

        return strtr($body, collect($params)->mapWithKeys(fn ($v, $k) => [':'.$k => (string) $v])->all());
    }
}
