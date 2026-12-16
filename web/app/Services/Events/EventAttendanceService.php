<?php

namespace App\Services\Events;

use App\Enums\Gate\Direction;
use App\Enums\Gate\GateStatus;
use App\Enums\Gate\PersonType;
use App\Models\Department;
use App\Models\Event;
use App\Models\GateEvent;
use App\Support\SchoolClock;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Provides event attendance data across all participants.
 * Class-section scoping (FacultyStudentScope) applies to class attendance, not event attendance.
 */
final class EventAttendanceService
{
    private const APPROVED = [
        GateStatus::Approved->value,
        GateStatus::ApprovedFlaggedUniform->value,
    ];

    /** @return array<string, mixed> */
    public function pagePayload(string $search = '', string $sortBy = 'name', string $sortDir = 'asc'): array
    {
        $now = SchoolClock::now();
        $ongoing = Event::currentActive($now);

        if ($ongoing !== null) {
            $rows = $this->attendeeRowsFor($ongoing);
            $filtered = $this->filterAndSort($rows, $search, $sortBy, $sortDir);

            return [
                'mode' => 'ongoing',
                'filters' => [
                    'search' => $search,
                    'sort_by' => $sortBy,
                    'sort_dir' => $sortDir,
                ],
                'ongoingEvent' => [
                    'id' => $ongoing->id,
                    'name' => $ongoing->name,
                    'event_type_label' => $ongoing->event_type->label(),
                    'event_date_label' => $ongoing->event_date?->format('F j, Y'),
                    'start_time' => $ongoing->start_time ? substr($ongoing->start_time, 0, 5) : null,
                    'end_time' => $ongoing->end_time ? substr($ongoing->end_time, 0, 5) : null,
                    'total_attendees' => $rows->count(),
                ],
                'attendees' => $filtered->values()->all(),
                'archive' => [],
            ];
        }

        $archive = Event::query()
            ->with('department')
            ->past($now)
            ->limit(25)
            ->get()
            ->map(function (Event $event) {
                $rows = $this->attendeeRowsFor($event);
                $departments = $rows
                    ->groupBy('department')
                    ->map(fn (Collection $group, string $dept) => [
                        'department' => $dept,
                        'attendees' => $group->count(),
                    ])
                    ->sortByDesc('attendees')
                    ->values()
                    ->all();

                return [
                    'id' => $event->id,
                    'name' => $event->name,
                    'event_type_label' => $event->event_type->label(),
                    'event_date' => $event->event_date?->toDateString(),
                    'event_date_label' => $event->event_date?->format('F j, Y'),
                    'start_time' => $event->start_time ? substr($event->start_time, 0, 5) : null,
                    'end_time' => $event->end_time ? substr($event->end_time, 0, 5) : null,
                    'is_cancelled' => $event->cancelled_at !== null,
                    'total_attendees' => $rows->count(),
                    'departments' => $departments,
                    'attendees' => $rows->sortBy('name')->values()->all(),
                ];
            })
            ->values()
            ->all();

        return [
            'mode' => 'archive',
            'filters' => [
                'search' => $search,
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
            ],
            'ongoingEvent' => null,
            'attendees' => [],
            'archive' => $archive,
        ];
    }

    public function exportCsv(
        ?int $eventId = null,
        string $search = '',
        string $sortBy = 'name',
        string $sortDir = 'asc',
    ): StreamedResponse {
        $now = SchoolClock::now();
        $event = $eventId !== null
            ? Event::query()->past($now)->findOrFail($eventId)
            : Event::currentActive($now);

        abort_if($event === null, 404, 'No active event to export.');

        $rows = $this->filterAndSort($this->attendeeRowsFor($event), $search, $sortBy, $sortDir);
        $slug = preg_replace('/[^a-z0-9]+/i', '-', strtolower($event->name)) ?: 'event';
        $filename = trim($slug, '-') . '-attendance.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Name', 'Student / ID No.', 'Department / Program', 'Entry Time', 'Exit Time']);

            foreach ($rows as $row) {
                fputcsv($out, [
                    $this->safeCsvCell($row['name']),
                    $this->safeCsvCell($row['student_number']),
                    $this->safeCsvCell($row['department']),
                    $this->safeCsvCell($row['entry_time']),
                    $this->safeCsvCell($row['exit_time'] ?? ''),
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Only exposes name, identifier, department/program, entry time, and exit time.
     * Never exposes payment status, uniform results, or guardian information.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function attendeeRowsFor(Event $event): Collection
    {
        $entries = GateEvent::query()
            ->with([
                'student.section.program',
                'faculty',
                'employee',
                'exitEvent',
            ])
            ->where('event_id', $event->id)
            ->where('direction', Direction::In->value)
            ->whereIn('status', self::APPROVED)
            ->orderBy('scanned_at')
            ->orderBy('id')
            ->get();

        $departmentsById = Department::query()->pluck('name', 'id');

        $grouped = [];
        foreach ($entries as $entry) {
            $key = match ($entry->person_type) {
                PersonType::Student => "student:{$entry->student_id}",
                PersonType::Faculty => "faculty:{$entry->faculty_id}",
                PersonType::Employee => "employee:{$entry->employee_id}",
                PersonType::Visitor => 'visitor:' . ($entry->visitor_name ?? $entry->id),
                default => "event:{$entry->id}",
            };

            $localEntry = SchoolClock::local($entry->scanned_at);
            $localExit = $entry->exitEvent?->scanned_at
                ? SchoolClock::local($entry->exitEvent->scanned_at)
                : null;

            if (! isset($grouped[$key])) {
                [$name, $identifier, $department] = $this->personSummary($entry, $departmentsById);

                $grouped[$key] = [
                    'id' => $key,
                    'name' => $name,
                    'student_number' => $identifier,
                    'department' => $department,
                    'entry_time' => $localEntry->format('g:i A'),
                    'entry_sort' => $localEntry->format('Y-m-d H:i:s'),
                    'exit_time' => $localExit?->format('g:i A'),
                    'exit_sort' => $localExit?->format('Y-m-d H:i:s'),
                ];
            } elseif ($localExit !== null) {
                $grouped[$key]['exit_time'] = $localExit->format('g:i A');
                $grouped[$key]['exit_sort'] = $localExit->format('Y-m-d H:i:s');
            }
        }

        return collect(array_values($grouped));
    }

    /** @return array{0: string, 1: string, 2: string} */
    private function personSummary(GateEvent $entry, Collection $departmentsById): array
    {
        if ($entry->person_type === PersonType::Student && $entry->student) {
            $s = $entry->student;
            $sec = $s->section;
            $deptId = $sec?->program?->department_id;
            $deptName = $deptId ? $departmentsById->get($deptId) : null;
            $programCode = $sec?->program?->code;

            $department = match (true) {
                $deptName && $programCode => "{$deptName} ({$programCode})",
                $deptName !== null => $deptName,
                $sec?->level === 'junior_high' => 'Junior High School',
                $sec?->level === 'senior_high' => 'Senior High School',
                default => 'Unassigned',
            };

            return [$s->displayName(), $s->student_number, $department];
        }

        if ($entry->person_type === PersonType::Faculty && $entry->faculty) {
            $dept = $entry->faculty->department_id
                ? ($departmentsById->get($entry->faculty->department_id) ?? 'Faculty')
                : 'Faculty';
            return [$entry->faculty->displayName(), $entry->faculty->employee_no, $dept];
        }

        if ($entry->person_type === PersonType::Employee && $entry->employee) {
            $office = $entry->employee->office ?? 'Staff';
            return [$entry->employee->displayName(), $entry->employee->employee_no, $office];
        }

        return [$entry->visitor_name ?? 'Visitor', 'VISITOR', 'Visitors / Non-LC'];
    }

    private function filterAndSort(
        Collection $rows,
        string $search,
        string $sortBy,
        string $sortDir,
    ): Collection {
        if ($search !== '') {
            $needle = mb_strtolower($search);
            $rows = $rows->filter(function (array $row) use ($needle) {
                return str_contains(mb_strtolower($row['name']), $needle)
                    || str_contains(mb_strtolower($row['student_number']), $needle)
                    || str_contains(mb_strtolower($row['department']), $needle);
            });
        }

        $desc = $sortDir === 'desc';

        return $rows->sortBy(function (array $row) use ($sortBy) {
            return match ($sortBy) {
                'student_number' => $row['student_number'],
                'department' => $row['department'],
                'entry_time' => $row['entry_sort'] ?? '9999-99-99 99:99:99',
                'exit_time' => $row['exit_sort'] ?? '9999-99-99 99:99:99',
                default => $row['name'],
            };
        }, SORT_REGULAR, $desc);
    }

    private function safeCsvCell(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }

        return $value;
    }
}
