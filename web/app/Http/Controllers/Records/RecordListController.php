<?php

namespace App\Http\Controllers\Records;

use App\Http\Controllers\Controller;
use App\Services\Accounts\ViewerPresenter;
use App\Enums\Accounts\AccountType;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class RecordListController extends Controller
{
    public function index(Request $request, ViewerPresenter $viewer): Response
    {
        // period handler
        $tab = $request->query('tab') === 'violations' ? 'violations' : 'attendance';
        $period = in_array($request->query('period'), ['daily', 'weekly', 'monthly'], true)
            ? $request->query('period')
            : 'daily';

        // person type handler
        $personType = in_array(
            $request->query('person_type'),
            ['students', 'faculty', 'employees', 'all'],
            true,
        )
            ? $request->query('person_type')
            : 'students';


        // faculty user role handler
        $user = $request->user();
        $accountType = $user?->account_type instanceof AccountType
            ? $user->account_type
            : AccountType::tryFrom((string) ($user?->account_type ?? ''));

        $isFaculty = $accountType === AccountType::Faculty;
        $facultyId = $isFaculty && $user->owner_type === 'faculty' && $user->owner_id
            ? (int) $user->owner_id
            : null;
        if ($isFaculty) {
            // lock them to only attendance and students
            $tab = 'attendance';
            $personType = 'students';
        }

        // search handler
        $search = trim((string) $request->query('search', ''));

        // sort handler
        $allowedSortColumns = $tab === 'violations'
            ? ['name', 'code', 'non_compliant', 'flagged']
            : ['name', 'code', 'present', 'absent', 'late'];

        $defaultSortBy = $tab === 'violations' ? 'flagged' : 'name';
        $defaultSortDir = $tab === 'violations' ? 'desc' : 'asc';

        $sortBy = in_array($request->query('sort_by'), $allowedSortColumns, true)
            ? $request->query('sort_by')
            : $defaultSortBy;

        $sortDir = in_array($request->query('sort_dir'), ['asc', 'desc'], true)
            ? $request->query('sort_dir')
            : $defaultSortDir;

        // date strip handler
        $anchor = $request->query('date')
            ? Carbon::parse($request->query('date'), config('app.timezone'))
            : Carbon::today();
        if ($anchor->isFuture()) {
            $anchor = Carbon::today();
        }

        [$start, $end] = match ($period) {
            'weekly' => [$anchor->copy()->startOfWeek(), $anchor->copy()->endOfWeek()],
            'monthly' => [$anchor->copy()->startOfMonth(), $anchor->copy()->endOfMonth()],
            default => [$anchor->copy()->startOfDay(), $anchor->copy()->endOfDay()],
        };

        $rows = $tab === 'violations'
            ? $this->violationSummaryRows($start, $end, $personType, $search)
            : $this->attendanceSummaryRows($start, $end, $personType, $search, $facultyId);

        $perPage = 8;
        $page = max(1, (int) $request->query('page', 1));

        $descending = $sortDir === 'desc';

        $rows = $rows->sort(function ($a, $b) use ($sortBy, $descending) {
            $valA = $a[$sortBy] ?? '';
            $valB = $b[$sortBy] ?? '';

            if (is_numeric($valA) && is_numeric($valB)) {
                $cmp = (float) $valA <=> (float) $valB;
            } else {
                $cmp = strnatcasecmp((string) $valA, (string) $valB);
            }

            return $descending ? -$cmp : $cmp;
        })->values();

        $paginator = new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(),
            $rows->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        $attendanceCount = $tab === 'attendance' ? $rows->count() : null;
        $violationCounts = $tab === 'violations'
            ? [
                'total' => $rows->sum(fn($r) => $r['non_compliant'] + $r['flagged']),
                'non_compliant' => $rows->sum('non_compliant'),
                'flagged' => $rows->sum('flagged'),
            ]
            : null;

        return Inertia::render('record-list/index', [
            'viewer' => $viewer->for($request->user()),
            'is_faculty' => $isFaculty,
            'filters' => [
                'tab' => $tab,
                'period' => $period,
                'person_type' => $personType,
                'date' => $anchor->toDateString(),
                'search' => $search,
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
            ],
            'records' => [
                'data' => $paginator->items(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
            ],
            'counts' => [
                'attendance' => $attendanceCount,
                'violations' => $violationCounts['total'] ?? null,
                'non_compliant' => $violationCounts['non_compliant'] ?? null,
                'flagged' => $violationCounts['flagged'] ?? null,
            ],
        ]);
    }

    private function attendanceSummaryRows(
        Carbon $start,
        Carbon $end,
        string $personType,
        string $search,
        ?int $facultyId = null
    ) {
        $hasAttendanceCol = Schema::hasColumn('gate_events', 'attendance_status');

        // for fetching faculty user's schedule
        $allowedSectionIds = null;
        if ($facultyId !== null) {
            $allowedSectionIds = DB::table('classes')
                ->join('schedules_acad', 'schedules_acad.class_id', '=', 'classes.id')
                ->where('classes.faculty_id', $facultyId)
                ->where('classes.status', 'active')
                ->distinct()
                ->pluck('classes.section_id')
                ->map(fn($id) => (int) $id)
                ->all();

            if (empty($allowedSectionIds)) {
                return collect();
            }
        }

        $eventsQuery = DB::table('gate_events')
            ->whereIn('direction', ['in', 'out'])
            ->whereIn('status', ['approved', 'approved_flagged_uniform', 'flagged'])
            ->where('scanned_at', '>=', $start)
            ->where('scanned_at', '<', $end->copy()->addSecond());

        match ($personType) {
            'faculty' => $eventsQuery->where('person_type', 'faculty')->whereNotNull('faculty_id'),
            'employees' => $eventsQuery->where('person_type', 'employee')->whereNotNull('employee_id'),
            'all' => $eventsQuery->whereIn('person_type', ['student', 'faculty', 'employee']),
            default => $eventsQuery->where('person_type', 'student')->whereNotNull('student_id'),
        };

        $events = $eventsQuery->orderBy('scanned_at')->get();

        $sectionMetaById = Schema::hasTable('sections')
            ? DB::table('sections')->select('id', 'name', 'level', 'program_id')->get()->keyBy('id')
            : collect();
        $programsById = Schema::hasTable('programs')
            ? DB::table('programs')->pluck('code', 'id')
            : collect();

        $acadSchedules = Schema::hasTable('schedules_acad')
            ? DB::table('schedules_acad')
            ->join('classes', 'classes.id', '=', 'schedules_acad.class_id')
            ->leftJoin('faculties', 'faculties.id', '=', 'classes.faculty_id')
            // faculty user schedule filter
            ->when($facultyId !== null, fn($q) => $q->where('classes.faculty_id', $facultyId)->where('classes.status', 'active'))
            ->select(
                'classes.section_id',
                'classes.faculty_id',
                'classes.subject_code',
                'classes.subject_name',
                'faculties.last_name as faculty_last_name',
                'faculties.first_name as faculty_first_name',
                'faculties.middle_name as faculty_middle_name',
                'faculties.suffix as faculty_suffix',
                'schedules_acad.day_of_week',
                'schedules_acad.start_time',
                'schedules_acad.grace_minutes',
            )
            ->get()
            : collect();

        $empSchedules = Schema::hasTable('schedules_emp')
            ? DB::table('schedules_emp')->where('is_active', true)->get()->keyBy(
                fn($s) => "{$s->employee_id}|{$s->day_of_week}",
            )
            : collect();

        $people = collect();

        if (in_array($personType, ['students', 'all'], true)) {
            $studentsQuery = DB::table('students')->orderBy('last_name')->orderBy('first_name');

            // filter only faculty user's students
            if ($allowedSectionIds !== null) {
                $studentsQuery->whereIn('section_id', $allowedSectionIds);
            }

            foreach ($studentsQuery->get() as $st) {
                $sec = $sectionMetaById->get($st->section_id);
                $meta = 'Student';
                if ($sec) {
                    $levelLabel = ucwords(str_replace('_', ' ', (string) $sec->level));
                    $sectionName = trim((string) $sec->name);
                    $programCode = $sec->program_id ? trim((string) ($programsById[$sec->program_id] ?? '')) : '';
                    $meta = strtolower((string) $sec->level) === 'college' && $programCode !== ''
                        ? "{$levelLabel} - {$programCode} {$sectionName}"
                        : ($sectionName !== '' ? "{$levelLabel} - {$sectionName}" : $levelLabel);
                }

                $people->push([
                    'key' => "student:{$st->id}",
                    'person_type' => 'student',
                    'person_id' => (int) $st->id,
                    'section_id' => $st->section_id ? (int) $st->section_id : null,
                    'name' => trim($st->last_name . ', ' . $st->first_name . ($st->middle_name ? ' ' . $st->middle_name . '.' : '')),
                    'code' => $st->student_number,
                    'meta' => $meta,
                ]);
            }
        }

        if (in_array($personType, ['faculty', 'all'], true) && Schema::hasTable('faculties')) {
            foreach (DB::table('faculties')->orderBy('last_name')->orderBy('first_name')->get() as $fac) {
                $people->push([
                    'key' => "faculty:{$fac->id}",
                    'person_type' => 'faculty',
                    'person_id' => (int) $fac->id,
                    'section_id' => null,
                    'name' => trim($fac->last_name . ', ' . $fac->first_name . ($fac->middle_name ? ' ' . $fac->middle_name . '.' : '')),
                    'code' => $fac->employee_no ?? "FAC-{$fac->id}",
                    'meta' => 'Faculty',
                ]);
            }
        }

        if (in_array($personType, ['employees', 'all'], true) && Schema::hasTable('employees')) {
            foreach (DB::table('employees')->orderBy('last_name')->orderBy('first_name')->get() as $emp) {
                $people->push([
                    'key' => "employee:{$emp->id}",
                    'person_type' => 'employee',
                    'person_id' => (int) $emp->id,
                    'section_id' => null,
                    'name' => trim($emp->last_name . ', ' . $emp->first_name . ($emp->middle_name ? ' ' . $emp->middle_name . '.' : '')),
                    'code' => $emp->employee_no ?? "EMP-{$emp->id}",
                    'meta' => $emp->office ?? 'Employee',
                ]);
            }
        }

        $scansByPersonDay = [];
        foreach ($events as $ev) {
            $personId = match ($ev->person_type) {
                'faculty' => $ev->faculty_id,
                'employee' => $ev->employee_id,
                default => $ev->student_id,
            };
            if (!$personId) {
                continue;
            }

            $key = "{$ev->person_type}:{$personId}";
            $dt = Carbon::parse($ev->scanned_at, config('app.timezone'));
            $day = $dt->toDateString();

            if (!isset($scansByPersonDay[$key][$day])) {
                $scansByPersonDay[$key][$day] = [
                    'first_in' => null,
                    'last_out' => null,
                    'stored_status' => null,
                    'is_event_entry' => false,
                ];
            }

            if ($ev->direction === 'in') {
                if ($scansByPersonDay[$key][$day]['first_in'] === null) {
                    $scansByPersonDay[$key][$day]['first_in'] = $dt;
                    $scansByPersonDay[$key][$day]['stored_status'] = $hasAttendanceCol ? $ev->attendance_status : null;
                    $scansByPersonDay[$key][$day]['is_event_entry'] = !empty($ev->event_id);
                }
            } else if ($ev->direction === 'out') {
                $scansByPersonDay[$key][$day]['last_out'] = $dt;
            }
        }

        $evaluateDay = function (
            string $type,
            int $personId,
            ?int $sectionId,
            Carbon $dayCarbon,
            ?array $scan,
        ) use ($acadSchedules, $empSchedules): ?string {
            $stored = $scan['stored_status'] ?? null;
            if ($stored === 'on_time') {
                return 'present';
            }
            if (in_array($stored, ['present', 'absent', 'late'], true)) {
                return $stored;
            }
            if (!empty($scan['is_event_entry'])) {
                return 'present';
            }

            $isoDay = $dayCarbon->dayOfWeekIso;
            $deadline = null;

            if ($type === 'student' && $sectionId) {
                $earliest = $acadSchedules
                    ->filter(fn($s) => (int) $s->section_id === $sectionId && (int) $s->day_of_week === $isoDay)
                    ->sortBy('start_time')
                    ->first();
                if ($earliest) {
                    $deadline = Carbon::parse($dayCarbon->toDateString() . ' ' . $earliest->start_time, config('app.timezone'))
                        ->addMinutes((int) $earliest->grace_minutes);
                }
            } elseif ($type === 'faculty') {
                $earliest = $acadSchedules
                    ->filter(fn($s) => (int) $s->faculty_id === $personId && (int) $s->day_of_week === $isoDay)
                    ->sortBy('start_time')
                    ->first();
                if ($earliest) {
                    $deadline = Carbon::parse($dayCarbon->toDateString() . ' ' . $earliest->start_time, config('app.timezone'))
                        ->addMinutes((int) $earliest->grace_minutes);
                }
            } elseif ($type === 'employee') {
                $shift = $empSchedules->get("{$personId}|{$isoDay}");
                if ($shift) {
                    $deadline = Carbon::parse($dayCarbon->toDateString() . ' ' . $shift->start_time, config('app.timezone'))
                        ->addMinutes((int) $shift->grace_minutes);
                }
            }

            if ($deadline === null) {
                return $scan ? 'present' : null;
            }

            $firstIn = $scan['first_in'] ?? null;
            if ($firstIn === null) {
                return 'absent';
            }

            return $firstIn->lte($deadline) ? 'present' : 'late';
        };

        $days = $this->daysInRange($start, $end);
        $needle = mb_strtolower($search);

        return $people
            ->map(function (array $person) use ($scansByPersonDay, $days, $evaluateDay, $acadSchedules) {
                $personScans = $scansByPersonDay[$person['key']] ?? [];
                $records = [];
                $present = 0;
                $absent = 0;
                $late = 0;

                foreach ($days as $dayCarbon) {
                    $dayKey = $dayCarbon->toDateString();
                    $scan = $personScans[$dayKey] ?? null;
                    $status = $evaluateDay(
                        $person['person_type'],
                        $person['person_id'],
                        $person['section_id'],
                        $dayCarbon,
                        $scan,
                    );

                    if ($status === null) {
                        continue;
                    }

                    if ($status === 'present') {
                        $present++;
                    } elseif ($status === 'absent') {
                        $absent++;
                    } elseif ($status === 'late') {
                        $late++;
                    }

                    $firstIn = $scan['first_in'] ?? null;
                    $lastOut = $scan['last_out'] ?? null;

                    $isoDay = $dayCarbon->dayOfWeekIso;
                    $matchedSchedule = null;

                    if ($person['person_type'] === 'student' && $person['section_id']) {
                        $matchedSchedule = $acadSchedules
                            ->filter(fn($s) => (int) $s->section_id === $person['section_id'] && (int) $s->day_of_week === $isoDay)
                            ->sortBy('start_time')
                            ->first();
                    } elseif ($person['person_type'] === 'faculty') {
                        $matchedSchedule = $acadSchedules
                            ->filter(fn($s) => (int) $s->faculty_id === $person['person_id'] && (int) $s->day_of_week === $isoDay)
                            ->sortBy('start_time')
                            ->first();
                    }

                    $subjectLabel = null;
                    $instructorLabel = null;
                    if ($matchedSchedule) {
                        $code = trim((string) ($matchedSchedule->subject_code ?? ''));
                        $subj = trim((string) ($matchedSchedule->subject_name ?? ''));
                        $subjectLabel = ($code !== '' && $subj !== null)
                            ? "{$code} - {$subj}"
                            : ($code !== '' ? $code : ($subj !== '' ? $subj : null));
                        
                        $facName = trim(
                            trim((string) ($matchedSchedule->faculty_last_name ?? ''))
                            . (
                                trim((string) ($matchedSchedule->faculty_first_name ?? '')) !== ''
                                    ? ', ' . trim((string) ($matchedSchedule->faculty_first_name ?? ''))
                                        . (!empty($matchedSchedule->faculty_middle_name) ? ' ' . trim((string) $matchedSchedule->faculty_middle_name) . '.' : '')
                                        . (!empty($matchedSchedule->faculty_suffix) ? ' ' . trim((string) $matchedSchedule->faculty_suffix) : '')
                                    : ''
                            ),
                            ', ',
                        );
                        $instructorLabel = $facName !== '' ? $facName : null;
                    }

                    $records[] = [
                        'id' => "{$person['key']}:{$dayKey}",
                        'date_label' => $dayCarbon->format('F j, Y'),
                        'date_ts' => $dayCarbon->timestamp,
                        'subject_label' => $subjectLabel,
                        'instructor_label' => $instructorLabel,
                        'marked' => ucfirst($status),
                        'entered' => $firstIn ? $firstIn->format('g:i A') : '---',
                        'exited' => $lastOut ? $lastOut->format('g:i A') : '---',
                    ];
                }

                return [
                    'id' => $person['key'],
                    'name' => $person['name'],
                    'code' => $person['code'],
                    'meta' => $person['meta'],
                    'present' => $present,
                    'absent' => $absent,
                    'late' => $late,
                    'records' => array_reverse($records),
                ];
            })
            ->filter(function (array $row) use ($needle) {
                if ($needle === '') {
                    return true;
                }

                return str_contains(mb_strtolower($row['name']), $needle)
                    || str_contains(mb_strtolower($row['code']), $needle);
            })
            // ---------------------------------------------------------------------
            // removes 0/0/0 records; 
            // TODO: discuss whether this is necessary or if a toggle should be added
            // ---------------------------------------------------------------------
            ->filter(function (array $row) use ($needle) {
                $hasAnyAttendance = ($row['present'] + $row['absent'] + $row['late']) > 0;
                if (!$hasAnyAttendance) {
                    return false;
                }

                if ($needle === '') {
                    return true;
                }

                return str_contains(mb_strtolower($row['name']), $needle)
                    || str_contains(mb_strtolower($row['code']), $needle);
            })
            // ---------------------------------------------------------------------
            ->values();
    }

    private function violationSummaryRows(Carbon $start, Carbon $end, string $personType, string $search)
    {
        $query = DB::table('gate_events')
            ->leftJoin('students', 'students.id', '=', 'gate_events.student_id')
            ->leftJoin('faculties', 'faculties.id', '=', 'gate_events.faculty_id')
            ->leftJoin('employees', 'employees.id', '=', 'gate_events.employee_id')
            ->where(function ($q) {
                $q->where('gate_events.status', 'like', '%flagged%')
                    ->orWhere('gate_events.uniform_status', 'non_compliant');
            })
            ->where('gate_events.scanned_at', '>=', $start)
            ->where('gate_events.scanned_at', '<', $end->copy()->addSecond());

        match ($personType) {
            'faculty' => $query->where('gate_events.person_type', 'faculty'),
            'employees' => $query->where('gate_events.person_type', 'employee'),
            'all' => $query->whereIn('gate_events.person_type', ['student', 'faculty', 'employee']),
            default => $query->where('gate_events.person_type', 'student'),
        };

        $events = $query
            ->orderByDesc('gate_events.scanned_at')
            ->select([
                'gate_events.id',
                'gate_events.person_type',
                'gate_events.student_id',
                'gate_events.faculty_id',
                'gate_events.employee_id',
                'gate_events.status',
                'gate_events.uniform_status',
                'gate_events.guard_user_id',
                'gate_events.decided_by',
                'gate_events.scanned_at',
                'students.student_number',
                'students.section_id as student_section_id',
                'students.last_name as student_last_name',
                'students.first_name as student_first_name',
                'students.middle_name as student_middle_name',
                'faculties.employee_no as faculty_employee_no',
                'faculties.last_name as faculty_last_name',
                'faculties.first_name as faculty_first_name',
                'employees.employee_no as employee_employee_no',
                'employees.office as employee_office',
                'employees.last_name as employee_last_name',
                'employees.first_name as employee_first_name',
            ])
            ->get();

        $sectionMetaById = Schema::hasTable('sections')
            ? DB::table('sections')->select('id', 'name', 'level', 'program_id')->get()->keyBy('id')
            : collect();
        $programsById = Schema::hasTable('programs')
            ? DB::table('programs')->pluck('code', 'id')
            : collect();

        $guardNamesById = collect();
        $guardIds = $events->pluck('guard_user_id')->filter()->unique()->all();
        if (!empty($guardIds) && Schema::hasTable('users')) {
            $userCols = Schema::getColumnListing('users');
            $selectCols = ['id'];
            foreach (['username', 'name', 'email'] as $col) {
                if (in_array($col, $userCols, true)) {
                    $selectCols[] = $col;
                }
            }
            $guardNamesById = DB::table('users')
                ->whereIn('id', $guardIds)
                ->get($selectCols)
                ->keyBy('id')
                ->map(function ($u) {
                    $handle = $u->username ?? ($u->email ?? "user#{$u->id}");
                    $full = $u->name ?? null;
                    return $full && $full !== $handle ? "{$handle} ({$full})" : $handle;
                });
        }

        $grouped = [];

        foreach ($events as $ev) {
            $personTypeKey = $ev->person_type ?? 'student';
            $personId = match ($personTypeKey) {
                'faculty' => $ev->faculty_id,
                'employee' => $ev->employee_id,
                default => $ev->student_id,
            };
            $key = $personId ? "{$personTypeKey}:{$personId}" : "event:{$ev->id}";

            if (!isset($grouped[$key])) {
                $studentMeta = 'Student';
                if ($personTypeKey === 'student' && !empty($ev->student_section_id)) {
                    $sec = $sectionMetaById->get($ev->student_section_id);
                    if ($sec) {
                        $levelLabel = ucwords(str_replace('_', ' ', (string) $sec->level));
                        $sectionName = trim((string) $sec->name);
                        $programCode = $sec->program_id ? trim((string) ($programsById[$sec->program_id] ?? '')) : '';
                        $studentMeta = strtolower((string) $sec->level) === 'college' && $programCode !== ''
                            ? "{$levelLabel} - {$programCode} {$sectionName}"
                            : ($sectionName !== '' ? "{$levelLabel} - {$sectionName}" : $levelLabel);
                    }
                }
                [$name, $code, $meta] = match ($personTypeKey) {
                    'faculty' => [
                        trim(($ev->faculty_last_name ?? '') . ', ' . ($ev->faculty_first_name ?? ''), ', '),
                        $ev->faculty_employee_no ?? 'FACULTY',
                        'Faculty',
                    ],
                    'employee' => [
                        trim(($ev->employee_last_name ?? '') . ', ' . ($ev->employee_first_name ?? ''), ', '),
                        $ev->employee_employee_no ?? 'EMPLOYEE',
                        $ev->employee_office ?? 'Employee',
                    ],
                    default => [
                        trim(
                            ($ev->student_last_name ?? '')
                                . ', '
                                . ($ev->student_first_name ?? '')
                                . ($ev->student_middle_name ? ' ' . $ev->student_middle_name . '.' : ''),
                            ', ',
                        ),
                        $ev->student_number ?? 'STUDENT',
                        $studentMeta,
                    ],
                };

                $grouped[$key] = [
                    'id' => $key,
                    'name' => $name !== '' ? $name : 'Unknown',
                    'code' => $code,
                    'meta' => $meta,
                    'non_compliant' => 0,
                    'flagged' => 0,
                    'violations' => [],
                ];
            }

            $isUniform = $ev->uniform_status === 'non_compliant';

            if ($isUniform) {
                $grouped[$key]['non_compliant']++;
            } else {
                $grouped[$key]['flagged']++;
            }

            $dt = Carbon::parse($ev->scanned_at, config('app.timezone'));
            $decidedByName = $ev->guard_user_id && $guardNamesById->has($ev->guard_user_id)
                ? $guardNamesById->get($ev->guard_user_id)
                : ($ev->decided_by ? ucfirst((string) $ev->decided_by) : 'System');

            $grouped[$key]['violations'][] = [
                'id' => $ev->id,
                'date_label' => $dt->format('F j, Y || g:i A'),
                'scanned_at_ts' => $dt->timestamp,
                'violation' => $isUniform ? 'Uniform Non-Compliant' : 'Flagged Entry',
                'flagged_by' => $decidedByName ?? 'Unknown',
            ];
        }

        $rows = collect(array_values($grouped));
        if ($search === '') {
            return $rows;
        }

        $needle = mb_strtolower($search);
        return $rows->filter(
            fn($r) => str_contains(mb_strtolower($r['name']), $needle)
                || str_contains(mb_strtolower($r['code']), $needle),
        )->values();
    }

    /**
     * @return list<Carbon>
     */
    private function daysInRange(Carbon $start, Carbon $end): array
    {
        $days = [];
        $cursor = $start->copy()->startOfDay();
        $last = $end->copy()->startOfDay();
        $today = Carbon::today(config('app.timezone'));

        if ($last->gt($today)) {
            $last = $today;
        }

        while ($cursor->lte($last)) {
            $days[] = $cursor->copy();
            $cursor->addDay();
        }

        return $days;
    }
}
