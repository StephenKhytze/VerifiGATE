<?php

namespace App\Services\Pickup;

use App\Models\Guardian;
use App\Models\PickupAuthorization;
use App\Models\SchoolYear;
use App\Models\Student;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Builder;

/** Who a guardian may collect, and how many people may collect one student. */
final class PickupRules
{
    /**
     * Students this guardian may collect: an active authorization, an enrolled student whose
     * section is in the current school year, and a section level that allows pickup.
     *
     * @return Collection<int, Student>
     */
    
    /** Students a visitor could collect today: enrolled, in the current school year and in an eligible level. */
    public function collectibleStudents(): Builder
    {
        return Student::query()
            ->where('enrollment_status', 'active')
            ->whereHas('section', fn ($section) => $section
                ->whereIn('level', (array) config('verifigate.pickup.eligible_levels'))
                ->whereIn('school_year_id', SchoolYear::query()->where('is_current', true)->select('id')));
    }

    /**
     * Students this guardian may collect: an active authorization, and a student who can be collected today.
     *
     * @return Collection<int, Student>
     */
    public function eligibleStudents(Guardian $guardian): Collection
    {
        // A deactivated guardian can no longer collect anyone
        if ($guardian->is_active === false) {
            return new Collection();
        }

        return $this->collectibleStudents()
            ->whereIn('id', PickupAuthorization::query()
                ->where('guardian_id', $guardian->getKey())
                ->where('is_active', true)
                ->select('student_id'))
            ->with('section.program')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();
    }

    public function activeAuthorizationCount(Student $student): int
    {
        return PickupAuthorization::query()
            ->where('student_id', $student->getKey())
            ->where('is_active', true)
            ->count();
    }

    /** False once the student already has the maximum number of active authorizations. */
    public function canAddAuthorization(Student $student): bool
    {
        return $this->activeAuthorizationCount($student) < (int) config('verifigate.pickup.max_authorizations');
    }
}
