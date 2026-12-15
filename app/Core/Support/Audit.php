<?php

namespace App\Core\Support;

use App\Core\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

class Audit
{
    public static function log(string $event, ?Model $subject = null, ?string $reason = null, array $properties = []): AuditLog
    {
        return AuditLog::create([
            'event' => $event,
            'user_id' => auth()->id(),
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'reason' => $reason,
            'properties' => $properties ?: null,
        ]);
    }
}
