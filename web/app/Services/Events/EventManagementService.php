<?php

namespace App\Services\Events;

use App\Enums\Events\EventType;
use App\Enums\Gate\Direction;
use App\Enums\Gate\GateStatus;
use App\Enums\Gate\PersonType;
use App\Models\Department;
use App\Models\Event;
use App\Models\EventPayment;
use App\Models\ExemptionType;
use App\Models\GateEvent;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use App\Support\SchoolClock;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Core Event Management business logic: calendar/archive payloads, overlap precedence,
 * private letter storage, scan-protected deletion/cancellation, payment lists, and /events/feed.
 */
final class EventManagementService
{
    public const LETTER_DISK = 'local';

    private const APPROVED = [
        GateStatus::Approved->value,
        GateStatus::ApprovedFlaggedUniform->value,
    ];

    /** @return array<string, mixed> */
    public function pagePayload(bool $includePayments = false): array
    {
        $now = SchoolClock::now();

        $calendarEvents = Event::query()
            ->with(['exemptionTypes', 'department'])
            ->withCount('gateEvents')
            ->when($includePayments, fn ($q) => $q->withCount(['payments as paid_count' => fn ($p) => $p->where('is_paid', true)]))
            ->whereNull('cancelled_at')
            ->orderBy('event_date')
            ->orderBy('start_time')
            ->orderBy('id')
            ->get()
            ->map(fn (Event $event) => $this->serializeEvent($event, $now, $includePayments))
            ->values()
            ->all();

        $upcomingMajor = Event::query()
            ->with(['exemptionTypes', 'department'])
            ->withCount('gateEvents')
            ->when($includePayments, fn ($q) => $q->withCount(['payments as paid_count' => fn ($p) => $p->where('is_paid', true)]))
            ->upcoming($now)
            ->where('event_type', EventType::Major->value)
            ->limit(6)
            ->get()
            ->map(fn (Event $event) => $this->serializeEvent($event, $now, $includePayments))
            ->values()
            ->all();

        $archive = Event::query()
            ->with(['exemptionTypes', 'department'])
            ->withCount('gateEvents')
            ->when($includePayments, fn ($q) => $q->withCount(['payments as paid_count' => fn ($p) => $p->where('is_paid', true)]))
            ->past($now)
            ->limit(25)
            ->get()
            ->map(function (Event $event) use ($now, $includePayments) {
                $serialized = $this->serializeEvent($event, $now, $includePayments);
                $departments = $this->departmentHeadcounts($event);
                $serialized['departments'] = $departments;
                $serialized['total_attendees'] = array_sum(array_column($departments, 'attendees'));

                return $serialized;
            })
            ->values()
            ->all();

        return [
            'today' => $now->toDateString(),
            'events' => $calendarEvents,
            'upcomingMajor' => $upcomingMajor,
            'archive' => $archive,
            'exemptionTypes' => ExemptionType::query()
                ->orderBy('id')
                ->get(['id', 'name'])
                ->map(fn (ExemptionType $type) => ['id' => $type->id, 'name' => $type->name])
                ->values()
                ->all(),
            'departments' => Department::query()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Department $dept) => ['id' => $dept->id, 'name' => $dept->name])
                ->values()
                ->all(),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function feed(): array
    {
        $now = SchoolClock::now();

        return Event::query()
            ->with('exemptionTypes')
            ->upcoming($now)
            ->get()
            ->map(fn (Event $event) => [
                'id' => $event->id,
                'name' => $event->name,
                'event_type' => $event->event_type->value,
                'event_date' => $event->event_date?->toDateString(),
                'start_time' => $event->start_time,
                'end_time' => $event->end_time,
                'requires_ticket' => $event->requires_ticket,
                'requires_uniform_check' => $event->requires_uniform_check,
                'is_active' => $event->isCurrentlyActive($now),
                'exemption_types' => $event->exemptionTypes
                    ->map(fn (ExemptionType $t) => ['id' => $t->id, 'name' => $t->name])
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * Detect overlapping active/scheduled events on the same Manila date and explain gate priority.
     *
     * @param  array{name?: ?string, requires_ticket?: bool, event_type?: string, start_time?: ?string, end_time?: ?string}  $candidate
     * @return array{has_overlap: bool, overlapping: list<array<string, mixed>>, priority_explanation: ?string}
     */
    public function overlapWarning(
        string $eventDate,
        ?string $startTime,
        ?string $endTime,
        ?int $ignoreId = null,
        array $candidate = [],
    ): array {
        $matches = Event::query()
            ->overlapping($eventDate, $startTime, $endTime, $ignoreId)
            ->prioritizedForGate()
            ->get();

        if ($matches->isEmpty()) {
            return [
                'has_overlap' => false,
                'overlapping' => [],
                'priority_explanation' => null,
            ];
        }

        $topExisting = $matches->first();
        $candScore = [
            (int) ($candidate['requires_ticket'] ?? false),
            ($candidate['event_type'] ?? EventType::Department->value) === EventType::Major->value ? 1 : 0,
            ($startTime || $endTime) ? 1 : 0,
        ];
        $existingScore = [
            (int) $topExisting->requires_ticket,
            $topExisting->event_type === EventType::Major ? 1 : 0,
            ($topExisting->start_time || $topExisting->end_time) ? 1 : 0,
        ];

        $candName = trim((string) ($candidate['name'] ?? '')) ?: 'This event';
        if ($candScore > $existingScore) {
            $winner = $candName;
            $reason = ($candidate['requires_ticket'] ?? false) && ! $topExisting->requires_ticket
                ? 'ticketed events take priority over unticketed events'
                : 'major or bounded-time events take priority';
        } elseif ($candScore < $existingScore) {
            $winner = $topExisting->name;
            $reason = $topExisting->requires_ticket && ! ($candidate['requires_ticket'] ?? false)
                ? 'ticketed events take priority over unticketed events'
                : 'major or bounded-time events take priority';
        } else {
            $winner = ($ignoreId === null || $ignoreId > $topExisting->id)
                ? $candName
                : $topExisting->name;
            $reason = 'when priority ties, the newer event record is selected by the gate';
        }

        return [
            'has_overlap' => true,
            'overlapping' => $matches->map(fn (Event $e) => [
                'id' => $e->id,
                'name' => $e->name,
                'event_type' => $e->event_type->value,
                'start_time' => $e->start_time,
                'end_time' => $e->end_time,
                'requires_ticket' => $e->requires_ticket,
            ])->values()->all(),
            'priority_explanation' => "During overlapping hours, the gate will enforce \"{$winner}\" ({$reason}).",
        ];
    }

    /** @param array<string, mixed> $data */
    public function create(User $actor, array $data, ?UploadedFile $letter): Event
    {
        return DB::transaction(function () use ($actor, $data, $letter) {
            $schoolYearId = SchoolYear::where('is_current', true)->firstOrFail()->id;

            $letterPath = null;
            $letterName = null;
            if ($letter) {
                $letterPath = Storage::disk(self::LETTER_DISK)->putFile('event-letters', $letter);
                $letterName = $letter->getClientOriginalName();
            }

            $event = Event::create([
                'school_year_id' => $schoolYearId,
                'name' => trim((string) $data['name']),
                'event_type' => $data['event_type'],
                'department_id' => $data['event_type'] === EventType::Major->value ? null : ($data['department_id'] ?? null),
                'event_date' => $data['event_date'],
                'start_time' => $data['start_time'] ?? null,
                'end_time' => $data['end_time'] ?? null,
                'requires_ticket' => (bool) $data['requires_ticket'],
                'requires_uniform_check' => (bool) $data['requires_uniform_check'],
                'capacity' => $data['capacity'] ?? null,
                'letter_path' => $letterPath,
                'letter_name' => $letterName,
                'created_by' => $actor->id,
            ]);

            $event->exemptionTypes()->sync($data['exemption_type_ids'] ?? []);

            return $event->load(['exemptionTypes', 'department']);
        });
    }

    /** @param array<string, mixed> $data */
    public function update(Event $event, array $data, ?UploadedFile $letter): Event
    {
        return DB::transaction(function () use ($event, $data, $letter) {
            $oldLetterPath = $event->letter_path;
            $letterPath = $event->letter_path;
            $letterName = $event->letter_name;

            if ($letter) {
                $letterPath = Storage::disk(self::LETTER_DISK)->putFile('event-letters', $letter);
                $letterName = $letter->getClientOriginalName();
            }

            $event->update([
                'name' => trim((string) $data['name']),
                'event_type' => $data['event_type'],
                'department_id' => $data['event_type'] === EventType::Major->value ? null : ($data['department_id'] ?? null),
                'event_date' => $data['event_date'],
                'start_time' => $data['start_time'] ?? null,
                'end_time' => $data['end_time'] ?? null,
                'requires_ticket' => (bool) $data['requires_ticket'],
                'requires_uniform_check' => (bool) $data['requires_uniform_check'],
                'capacity' => $data['capacity'] ?? null,
                'letter_path' => $letterPath,
                'letter_name' => $letterName,
            ]);

            if ($letter && $oldLetterPath && $oldLetterPath !== $letterPath) {
                Storage::disk(self::LETTER_DISK)->delete($oldLetterPath);
            }

            $event->exemptionTypes()->sync($data['exemption_type_ids'] ?? []);

            return $event->fresh(['exemptionTypes', 'department']);
        });
    }

    public function cancel(Event $event): Event
    {
        if ($event->cancelled_at === null) {
            $event->update(['cancelled_at' => now()]);
        }

        return $event->fresh();
    }

    public function delete(Event $event): void
    {
        if ($event->gateEvents()->exists()) {
            throw ValidationException::withMessages([
                'event' => 'This event already has gate scan records and cannot be deleted. Cancel or archive it instead.',
            ]);
        }

        DB::transaction(function () use ($event) {
            $letterPath = $event->letter_path;
            $event->exemptionTypes()->detach();
            $event->payments()->delete();
            $event->delete();

            if ($letterPath) {
                Storage::disk(self::LETTER_DISK)->delete($letterPath);
            }
        });
    }

    /** @return array<string, mixed> */
    public function paymentsPage(
        Event $event,
        string $search = '',
        string $status = 'all',
        int $perPage = 15,
    ): array {
        $query = Student::query()
            ->leftJoin('event_payments', function ($join) use ($event) {
                $join->on('event_payments.student_id', '=', 'students.id')
                    ->where('event_payments.event_id', '=', $event->id);
            })
            ->leftJoin('sections', 'sections.id', '=', 'students.section_id')
            ->leftJoin('programs', 'programs.id', '=', 'sections.program_id')
            ->leftJoin('users as markers', 'markers.id', '=', 'event_payments.marked_by')
            ->select([
                'students.id',
                'students.student_number',
                'students.first_name',
                'students.middle_name',
                'students.last_name',
                'students.suffix',
                'sections.level as section_level',
                'sections.year_or_grade as year_or_grade',
                'sections.name as section_name',
                'programs.code as program_code',
                DB::raw('COALESCE(event_payments.is_paid, 0) as is_paid'),
                'event_payments.marked_at',
                'markers.name as marked_by_name',
                'markers.username as marked_by_username',
            ]);

        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $query->where(function ($q) use ($like) {
                $q->where('students.student_number', 'like', $like)
                    ->orWhere('students.last_name', 'like', $like)
                    ->orWhere('students.first_name', 'like', $like);
            });
        }

        if ($status === 'paid') {
            $query->where('event_payments.is_paid', true);
        } elseif ($status === 'unpaid') {
            $query->where(fn ($q) => $q->whereNull('event_payments.is_paid')->orWhere('event_payments.is_paid', false));
        }

        $paginated = $query
            ->orderBy('students.last_name')
            ->orderBy('students.first_name')
            ->orderBy('students.id')
            ->paginate($perPage);

        $paidCount = $event->payments()->where('is_paid', true)->count();
        $totalStudents = Student::query()->count();

        $rows = collect($paginated->items())->map(function ($row) {
            $mi = $row->middle_name ? ' ' . mb_substr($row->middle_name, 0, 1) . '.' : '';
            $suffix = $row->suffix ? ' ' . $row->suffix : '';
            $name = trim("{$row->last_name}{$suffix}, {$row->first_name}{$mi}");
            $group = $row->program_code
                ? "{$row->program_code} {$row->year_or_grade}-{$row->section_name}"
                : ($row->section_level ? ucwords(str_replace('_', ' ', (string) $row->section_level)) . " {$row->year_or_grade}-{$row->section_name}" : '—');

            return [
                'student_id' => (int) $row->id,
                'student_number' => $row->student_number,
                'name' => $name,
                'section' => $group,
                'is_paid' => (bool) $row->is_paid,
                'marked_by' => $row->marked_by_name ?? $row->marked_by_username,
                'marked_at' => $row->marked_at
                    ? SchoolClock::fromDatabase((string) $row->marked_at)->format('M j, Y g:i A')
                    : null,
            ];
        })->values()->all();

        return [
            'rows' => $rows,
            'summary' => [
                'total_students' => $totalStudents,
                'paid' => $paidCount,
                'unpaid' => max(0, $totalStudents - $paidCount),
            ],
            'pagination' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'total' => $paginated->total(),
                'per_page' => $paginated->perPage(),
            ],
        ];
    }

    /** @param list<int> $studentIds */
    public function markPayments(Event $event, User $actor, array $studentIds, bool $isPaid): void
    {
        $now = now();
        DB::transaction(function () use ($event, $actor, $studentIds, $isPaid, $now) {
            foreach (array_unique($studentIds) as $studentId) {
                EventPayment::updateOrCreate(
                    ['event_id' => $event->id, 'student_id' => (int) $studentId],
                    [
                        'is_paid' => $isPaid,
                        'marked_by' => $actor->id,
                        'marked_at' => $now,
                    ],
                );
            }
        });
    }

    /** @return list<array{department: string, attendees: int}> */
    private function departmentHeadcounts(Event $event): array
    {
        $totals = [];

        $studentRows = GateEvent::query()
            ->leftJoin('students', 'students.id', '=', 'gate_events.student_id')
            ->leftJoin('sections', 'sections.id', '=', 'students.section_id')
            ->leftJoin('programs', 'programs.id', '=', 'sections.program_id')
            ->leftJoin('departments', 'departments.id', '=', 'programs.department_id')
            ->where('gate_events.event_id', $event->id)
            ->where('gate_events.direction', Direction::In->value)
            ->where('gate_events.person_type', PersonType::Student->value)
            ->whereIn('gate_events.status', self::APPROVED)
            ->selectRaw("COALESCE(departments.name, CASE sections.level WHEN 'junior_high' THEN 'Junior High School' WHEN 'senior_high' THEN 'Senior High School' ELSE 'Unassigned' END) as department_label, COUNT(DISTINCT gate_events.student_id) as attendees")
            ->groupBy('department_label')
            ->get();

        foreach ($studentRows as $r) {
            $label = (string) $r->department_label;
            $totals[$label] = ($totals[$label] ?? 0) + (int) $r->attendees;
        }

        $facultyRows = GateEvent::query()
            ->leftJoin('faculties', 'faculties.id', '=', 'gate_events.faculty_id')
            ->leftJoin('departments', 'departments.id', '=', 'faculties.department_id')
            ->where('gate_events.event_id', $event->id)
            ->where('gate_events.direction', Direction::In->value)
            ->where('gate_events.person_type', PersonType::Faculty->value)
            ->whereIn('gate_events.status', self::APPROVED)
            ->selectRaw("COALESCE(departments.name, 'Faculty') as department_label, COUNT(DISTINCT gate_events.faculty_id) as attendees")
            ->groupBy('department_label')
            ->get();

        foreach ($facultyRows as $r) {
            $label = (string) $r->department_label;
            $totals[$label] = ($totals[$label] ?? 0) + (int) $r->attendees;
        }

        $employeeCount = GateEvent::query()
            ->where('event_id', $event->id)
            ->where('direction', Direction::In->value)
            ->where('person_type', PersonType::Employee->value)
            ->whereIn('status', self::APPROVED)
            ->distinct('employee_id')
            ->count('employee_id');

        if ($employeeCount > 0) {
            $totals['Staff / Employees'] = ($totals['Staff / Employees'] ?? 0) + $employeeCount;
        }

        $visitorCount = GateEvent::query()
            ->where('event_id', $event->id)
            ->where('direction', Direction::In->value)
            ->where('person_type', PersonType::Visitor->value)
            ->whereIn('status', self::APPROVED)
            ->get(['id', 'visitor_name'])
            ->unique(fn ($r) => $r->visitor_name ?? "id:{$r->id}")
            ->count();

        if ($visitorCount > 0) {
            $totals['Visitors / Non-LC'] = ($totals['Visitors / Non-LC'] ?? 0) + $visitorCount;
        }

        $out = [];
        foreach ($totals as $department => $attendees) {
            if ($attendees > 0) {
                $out[] = ['department' => $department, 'attendees' => $attendees];
            }
        }

        usort($out, fn ($a, $b) => [$b['attendees'], $a['department']] <=> [$a['attendees'], $b['department']]);

        return $out;
    }

    /** @return array<string, mixed> */
    private function serializeEvent(Event $event, $now, bool $includePayments = false): array
    {
        $payload = [
            'id' => $event->id,
            'name' => $event->name,
            'event_type' => $event->event_type->value,
            'event_type_label' => $event->event_type->label(),
            'department_id' => $event->department_id,
            'department_name' => $event->department?->name,
            'event_date' => $event->event_date?->toDateString(),
            'event_date_label' => $event->event_date?->format('M j, Y'),
            'start_time' => $event->start_time ? substr($event->start_time, 0, 5) : null,
            'end_time' => $event->end_time ? substr($event->end_time, 0, 5) : null,
            'requires_ticket' => $event->requires_ticket,
            'requires_uniform_check' => $event->requires_uniform_check,
            'capacity' => $event->capacity,
            'has_letter' => $event->letter_path !== null,
            'letter_name' => $event->letter_name,
            'letter_url' => $event->letter_path ? "/events/{$event->id}/letter" : null,
            'is_active' => $event->isCurrentlyActive($now),
            'is_cancelled' => $event->cancelled_at !== null,
            'has_scans' => (int) ($event->gate_events_count ?? 0) > 0,
            'exemption_type_ids' => $event->exemptionTypes->pluck('id')->values()->all(),
            'exemption_types' => $event->exemptionTypes
                ->map(fn (ExemptionType $t) => ['id' => $t->id, 'name' => $t->name])
                ->values()
                ->all(),
        ];

        if ($includePayments) {
            $payload['paid_count'] = (int) ($event->paid_count ?? 0);
        }

        return $payload;
    }
}
