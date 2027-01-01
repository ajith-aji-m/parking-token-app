<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class AuditLogger
{
    public function log(User $actor, string $action, ?Model $subject = null, ?string $field = null, mixed $old = null, mixed $new = null, ?string $visitId = null, ?string $reason = null): void
    {
        AuditLog::create([
            'organisation_id' => $actor->organisation_id,
            'user_id' => $actor->id,
            'visit_id' => $visitId,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'action' => $action,
            'field' => $field,
            'old_value' => is_scalar($old) || $old === null ? $old : json_encode($old),
            'new_value' => is_scalar($new) || $new === null ? $new : json_encode($new),
            'reason' => $reason,
        ]);
    }
}
