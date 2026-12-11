<?php

namespace App\Services\Accounts;

use App\Enums\Accounts\AuditAction;
use App\Models\AccountAuditLog;
use App\Models\User;
use Illuminate\Support\Str;

class AccountAuditor
{
    /** @param array<string, mixed> $details */
    public function record(?User $actor, ?User $subject, AuditAction $action, array $details = []): AccountAuditLog
    {
        return AccountAuditLog::query()->create([
            'actor_id' => $actor?->id,
            'actor_label' => $actor ? $this->label($actor) : null,
            'subject_id' => $subject?->id,
            'subject_label' => $subject ? $this->label($subject) : null,
            'action' => $action,
            'details' => $details === [] ? null : $details,
            'created_at' => now(),
        ]);
    }

    private function label(User $user): string
    {
        return Str::limit($user->username ?? $user->name, 100, '');
    }
}
