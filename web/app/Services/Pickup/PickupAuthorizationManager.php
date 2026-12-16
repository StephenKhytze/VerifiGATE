<?php

namespace App\Services\Pickup;

use App\Enums\Visitors\AuditAction;
use App\Models\Guardian;
use App\Models\PickupAuthorization;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class PickupAuthorizationManager
{
    public function __construct(private VisitorAuditor $audit, private PickupRules $rules)
    {
    }

    /** @throws PickupRuleViolation */
    public function add(User $actor, Guardian $guardian, Student $student, ?string $relationship = null): PickupAuthorization
    {
        return DB::transaction(function () use ($actor, $guardian, $student, $relationship) {
            // Lock the student so two admins adding at the same moment cannot both pass the cap
            Student::whereKey($student->getKey())->lockForUpdate()->firstOrFail();

            $guardianActive = Guardian::whereKey($guardian->getKey())->where('is_active', true)->exists();
            if (! $guardianActive) {
                throw PickupRuleViolation::guardianInactive();
            }

            if (! in_array($student->academic_level, (array) config('verifigate.pickup.eligible_levels'), true)) {
                throw PickupRuleViolation::notEligibleLevel();
            }

            $existing = PickupAuthorization::query()
                ->where('guardian_id', $guardian->getKey())
                ->where('student_id', $student->getKey())
                ->first();

            if ($existing?->is_active) {
                throw PickupRuleViolation::alreadyAuthorized();
            }
            if (! $this->rules->canAddAuthorization($student)) {
                throw PickupRuleViolation::capReached();
            }

            $relationship = is_string($relationship) && trim($relationship) !== '' ? trim($relationship) : null;

            // A removed authorization is restored, because a guardian and student pair is unique
            $authorization = $existing ?? new PickupAuthorization;
            $authorization->forceFill([
                'guardian_id' => $guardian->getKey(),
                'student_id' => $student->getKey(),
                'relationship' => $relationship,
                'is_active' => true,
            ]);
            $authorization->save();

            $this->audit->record($actor, AuditAction::AuthorizationAdded, $guardian, $student);

            return $authorization;
        });
    }

    /** @throws PickupRuleViolation */
    public function remove(User $actor, PickupAuthorization $authorization): void
    {
        DB::transaction(function () use ($actor, $authorization) {
            $row = PickupAuthorization::whereKey($authorization->getKey())->lockForUpdate()->firstOrFail();

            if (! $row->is_active) {
                return;   // already removed
            }
            if ($row->notify_on_entry) {
                throw PickupRuleViolation::assignedGuardian();
            }

            $row->forceFill(['is_active' => false])->save();
            $this->audit->record($actor, AuditAction::AuthorizationRemoved, $row->guardian, $row->student);
        });
    }
}
