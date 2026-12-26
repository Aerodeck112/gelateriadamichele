<?php

namespace App\Domain\Access;

use App\Domain\Access\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

final class Audit
{
    private const SECRET = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'token'];

    public static function log(string $action, ?Model $subject = null, array $changes = [], ?int $locationId = null): void
    {
        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'location_id' => $locationId,
            'changes' => array_diff_key($changes, array_flip(self::SECRET)) ?: null,
            'ip' => request()?->ip(),
        ]);
    }
}
