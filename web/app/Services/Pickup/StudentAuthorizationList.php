<?php

namespace App\Services\Pickup;

use App\Models\PickupAuthorization;
use App\Models\Student;
use App\Services\IdScan\GatePresenter;
use App\Support\SearchTerm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class StudentAuthorizationList
{
    /** A fixed list of columns: user input is only ever a bound value. */
    private const SEARCH_COLUMNS = ['last_name', 'first_name', 'middle_name', 'student_number'];

    private const LEVEL_LABELS = ['elem' => 'Elementary', 'junior_high' => 'Junior High'];

    public function __construct(private PickupRules $rules)
    {
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|null>}
     */
    public function paginate(StudentPickupFilters $filters, int $perPage = 10): array
    {
        $page = $this->query($filters)->paginate($perPage);

        if ($page->lastPage() > 0 && $page->currentPage() > $page->lastPage()) {
            $page = $this->query($filters)->paginate($perPage, page: $page->lastPage());
        }

        $counts = PickupAuthorization::query()
            ->whereIn('student_id', $page->getCollection()->pluck('id'))
            ->where('is_active', true)
            ->selectRaw('student_id, count(*) as total')
            ->groupBy('student_id')
            ->pluck('total', 'student_id');
        $max = (int) config('verifigate.pickup.max_authorizations');

        return [
            'data' => $page->getCollection()
                ->map(fn (Student $student) => [
                    'id' => $student->id,
                    'name' => $student->displayName(),
                    'student_number' => $student->student_number,
                    'section' => GatePresenter::sectionLabel($student->section),
                    'authorizations' => (int) ($counts[$student->id] ?? 0),
                    'max' => $max,
                ])
                ->values()
                ->all(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
            ],
        ];
    }

    /** @return list<array{value: string, label: string}> */
    public function levelOptions(): array
    {
        return collect((array) config('verifigate.pickup.eligible_levels'))
            ->map(fn (string $level) => [
                'value' => $level,
                'label' => self::LEVEL_LABELS[$level] ?? Str::headline($level),
            ])
            ->values()
            ->all();
    }

    private function query(StudentPickupFilters $filters): Builder
    {
        $query = $this->rules->collectibleStudents()->with('section.program');

        if ($filters->level !== null) {
            $query->whereHas('section', fn ($section) => $section->where('level', $filters->level));
        }

        foreach ($filters->words() as $word) {
            $like = SearchTerm::like($word);

            $query->where(function (Builder $group) use ($like) {
                foreach (self::SEARCH_COLUMNS as $column) {
                    $group->orWhere($column, 'like', $like);
                }
            });
        }

        return $query->orderBy('last_name')->orderBy('first_name')->orderBy('id');
    }
}
