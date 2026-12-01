<?php

namespace App\Services\Reports;

use App\Enums\Gate\AttendanceStatus;
use App\Enums\Gate\Direction;
use App\Enums\Gate\GateStatus;
use App\Enums\Gate\PersonType;
use App\Models\Student;
use App\Support\SchoolClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class AttendanceReport
{
    private const APPROVED = [GateStatus::Approved->value, GateStatus::ApprovedFlaggedUniform->value];

    public function __construct(private AbsenceProvider $absence)
    {
    }

    /** @return array{present: int, late: int, absent: int} */
    public function totals(Builder $students, ReportPeriod $period): array
    {
        $days = $this->days($students, $period);
        $ids = (clone $students)->pluck('students.id')->all();

        return [
            'present' => array_sum(array_column($days, 'present')),
            'late' => array_sum(array_column($days, 'late')),
            'absent' => array_sum($this->absence->forStudents($ids, $period)),
        ];
    }

    /**
     * The record list: students alphabetically with their own counts.
     *
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function records(Builder $students, ReportPeriod $period, int $limit): array
    {
        $page = (clone $students)->orderBy('last_name')->orderBy('first_name')->limit($limit)->get();
        $ids = $page->pluck('id')->all();
        $days = $this->days($students, $period, $ids);
        $absent = $this->absence->forStudents($ids, $period);

        $rows = $page->map(fn ($student) => [
            'id' => $student->id,
            'name' => $student->displayName(),
            'student_number' => $student->student_number,
            'present' => $days[$student->id]['present'] ?? 0,
            'absent' => $absent[$student->id] ?? 0,
            'late' => $days[$student->id]['late'] ?? 0,
        ])->values()->all();

        return ['rows' => $rows, 'total' => (clone $students)->count()];
    }

    /**
     * Rows for exactly these students, in the order given (used by the print ranking).
     *
     * @param list<int> $ids
     * @return list<array<string, mixed>>
     */
    public function rowsFor(array $ids, ReportPeriod $period): array
    {
        if ($ids === []) {
            return [];
        }

        $students = Student::query()->whereIn('id', $ids)->get()->keyBy('id');
        $days = $this->days(Student::query()->whereIn('students.id', $ids), $period);

        return array_map(fn (int $id) => [
            'id' => $id,
            'name' => $students[$id]->displayName(),
            'student_number' => $students[$id]->student_number,
            'present' => $days[$id]['present'] ?? 0,
            'late' => $days[$id]['late'] ?? 0,
        ], $ids);
    }

    /**
     * School days with an approved entry, per student id. The first approved entry of a day
     * decides whether that day is Present (on time, or no status) or Late.
     *
     * @param list<int>|null $onlyIds
     * @return array<int, array{present: int, late: int}>
     */
    private function days(Builder $students, ReportPeriod $period, ?array $onlyIds = null): array
    {
        $query = DB::table('gate_events')
            ->join('students', 'students.id', '=', 'gate_events.student_id')
            ->join('sections', 'sections.id', '=', 'students.section_id')
            ->where('gate_events.direction', Direction::In->value)
            ->where('gate_events.person_type', PersonType::Student->value)
            ->whereIn('gate_events.status', self::APPROVED)
            ->where('gate_events.scanned_at', '>=', $period->queryStart())
            ->where('gate_events.scanned_at', '<', $period->queryEnd())
            ->whereIn('gate_events.student_id', (clone $students)->select('students.id'))
            ->orderBy('gate_events.scanned_at')
            ->orderBy('gate_events.id');

        if ($onlyIds !== null) {
            $query->whereIn('gate_events.student_id', $onlyIds);
        }

        $first = [];
        foreach ($query->get(['gate_events.student_id', 'gate_events.scanned_at', 'gate_events.attendance_status', 'sections.level']) as $row) {
            $local = SchoolClock::fromDatabase($row->scanned_at);
            $schoolDays = config("verifigate.reports.school_days.{$row->level}", [1, 2, 3, 4, 5]);

            if (! in_array($local->dayOfWeekIso, $schoolDays, true)) {
                continue;
            }

            $first[$row->student_id][$local->format('Y-m-d')] ??= $row->attendance_status === AttendanceStatus::Late->value;
        }

        $counts = [];
        foreach ($first as $id => $perDay) {
            $late = count(array_filter($perDay));
            $counts[$id] = ['present' => count($perDay) - $late, 'late' => $late];
        }

        return $counts;
    }
}
