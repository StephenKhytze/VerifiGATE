<?php

namespace App\Services\Pickup;

use App\Models\Guardian;
use App\Models\PickupAuthorization;
use App\Models\Student;
use App\Services\IdScan\GatePresenter;
use App\Support\SearchTerm;
use Illuminate\Database\Eloquent\Builder;

class StudentAuthorizationPanel
{
    /** @return array<string, mixed> */
    public function for(Student $student): array
    {
        $student->loadMissing('section.program');

        $rows = PickupAuthorization::query()
            ->with('guardian')
            ->where('student_id', $student->getKey())
            ->where('is_active', true)
            ->orderByDesc('notify_on_entry')
            ->orderBy('id')
            ->get();

        return [
            'student' => [
                'id' => $student->id,
                'name' => $student->displayName(),
                'student_number' => $student->student_number,
                'section' => GatePresenter::sectionLabel($student->section),
            ],
            'authorizations' => $rows->map(fn (PickupAuthorization $row) => [
                'id' => $row->id,
                'guardian' => $row->guardian?->displayName() ?? '—',
                'relationship' => $row->relationship,
                'assigned' => (bool) $row->notify_on_entry,
                'guardian_active' => (bool) ($row->guardian?->is_active ?? false),
            ])->values()->all(),
            'limit' => [
                'used' => $rows->count(),
                'max' => (int) config('verifigate.pickup.max_authorizations'),
            ],
        ];
    }

    /**
     * Active guardians who are not already authorized for this student.
     *
     * @return list<array{id: int, name: string}>
     */
    public function guardianOptions(Student $student, ?string $search, int $limit = 8): array
    {
        $query = Guardian::query()
            ->where('is_active', true)
            ->whereNotIn('id', PickupAuthorization::query()
                ->where('student_id', $student->getKey())
                ->where('is_active', true)
                ->select('guardian_id'));

        foreach (SearchTerm::words(SearchTerm::clean($search)) as $word) {
            $like = SearchTerm::like($word);

            $query->where(function (Builder $group) use ($like) {
                foreach (['last_name', 'first_name', 'middle_name'] as $column) {
                    $group->orWhere($column, 'like', $like);
                }
            });
        }

        return $query->orderBy('last_name')->orderBy('first_name')->limit($limit)->get()
            ->map(fn (Guardian $guardian) => ['id' => $guardian->id, 'name' => $guardian->displayName()])
            ->values()
            ->all();
    }
}
