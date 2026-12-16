<?php

namespace App\Services\Pickup;

use App\Enums\Visitors\AuditAction;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use App\Models\VisitorAuditLog;
use Illuminate\Support\Str;

/** Writes the visitor audit log. Ids and field names only: no personal data is copied into it. */
final class VisitorAuditor
{
    /** @param array<string, mixed> $details */
    public function record(
        ?User $actor,
        AuditAction $action,
        ?Guardian $guardian = null,
        ?Student $student = null,
        array $details = [],
    ): VisitorAuditLog {
        return VisitorAuditLog::create([
            'actor_id' => $actor?->getKey(),
            'actor_label' => $actor ? Str::limit((string) $actor->username, 100, '') : null,
            'guardian_id' => $guardian?->getKey(),
            'student_id' => $student?->getKey(),
            'action' => $action,
            'details' => $details === [] ? null : $details,
            'created_at' => now(),
        ]);
    }
}
