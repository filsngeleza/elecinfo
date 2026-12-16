<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class Audit
{
    private const REDACT = ['password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes', 'public_token_hash'];

    public static function log(string $event, ?Model $subject = null, array $changes = [], ?int $userId = null): AuditLog
    {
        $req = app()->runningInConsole() ? null : request();

        return AuditLog::query()->create([
            'user_id' => $userId ?? auth()->id(),
            'event' => $event,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'changes' => $changes ? Arr::except($changes, self::REDACT) : null,
            'ip' => $req?->ip(),
            'user_agent' => $req ? substr((string) $req->userAgent(), 0, 255) : null,
        ]);
    }
}
