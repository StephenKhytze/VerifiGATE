<?php

namespace App\Http\Controllers\Logs;

use App\Http\Controllers\Controller;
use App\Services\Accounts\ViewerPresenter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

/**
 * School Logs page (/logs, frontend: resources/js/pages/school-logs/index.tsx).
 * Aggregates daily/weekly/monthly gate_events per person, resolves present/absent/late
 * from stored attendance_status or class schedules, and marks event entries present without lateness.
 */
class SchoolLogsController extends Controller
{
  public function index(Request $request, ViewerPresenter $viewer): Response
  {

    $period = in_array($request->query('period'), ['daily', 'weekly', 'monthly'], true)
      ? $request->query('period')
      : 'daily';

    // get types of people
    $personType = in_array(
      $request->query('person_type'),
      ['students', 'visitors', 'faculty', 'employees', 'all'],
      true
    )
      ? $request->query(('person_type'))
      : 'students';

    // get selected status tab
    $statusTab = in_array($request->query('status_tab'), ['present', 'absent', 'late'], true)
      ? $request->query('status_tab')
      : null;

    // visitor/all handler
    if (!in_array($personType, ['students', 'faculty', 'employees'], true)) {
      $statusTab = null;
    }

    // search and sort handler
    $search = trim((string) $request->query('search', ''));
    $sortBy = in_array($request->query('sort_by'), ['name', 'code', 'group', 'entered', 'exited'], true)
      ? $request->query('sort_by')
      : 'name';
    $sortDir = $request->query('sort_dir') === 'desc' ? 'desc' : 'asc';

    $dateParam = $request->query('date');
    $anchor = $dateParam ? Carbon::parse($dateParam, config('app.timezone')) : Carbon::today();

    if ($anchor->isFuture()) {
      $anchor = Carbon::today();
    }

    // resolve start/end window and card subtitle based on selected period
    [$start, $end, $dateLabel] = match ($period) {
      'weekly' => [
        $anchor->copy()->startOfWeek(),
        $anchor->copy()->endOfWeek(),
        $anchor->copy()->startOfWeek()->format('M j') . ' - ' . $anchor->copy()->endOfWeek()->format('M j Y'), // "Sep 13 - Sep 19 2026"
      ],
      'monthly' => [
        $anchor->copy()->startOfMonth(),
        $anchor->copy()->endOfMonth(),
        $anchor->format('F Y'), // "September 2026"
      ],
      default => [
        $anchor->copy()->startOfDay(),
        $anchor->copy()->endOfDay(),
        $anchor->format('l, F j'), // "Saturday, September 12"
      ]
    };

    $allowedStatuses = ['approved', 'approved_flagged_uniform', 'flagged'];

    $baseQuery = DB::table('gate_events')
      ->whereIn('status', $allowedStatuses)
      ->where('scanned_at', '>=', $start)
      ->where('scanned_at', '<', $end->copy()->addSecond());

    match ($personType) {
      'students' => $baseQuery->where('person_type', 'student'),
      'visitors' => $baseQuery->where('person_type', 'visitor'),
      'faculty' => $baseQuery->where('person_type', 'faculty'),
      'employees' => $baseQuery->where('person_type', 'employee'),
      // only fetched records with valid types; add 'unknown' if we necessary
      'all' => $baseQuery->whereIn('person_type', ['student', 'visitor', 'faculty', 'employee']),
    };

    $personKeySql = "CASE person_type
      WHEN 'student' THEN CONCAT('student:', student_id)
      WHEN 'visitor' THEN CONCAT('visitor:', visitor_name)
      WHEN 'faculty' THEN CONCAT('faculty:', faculty_id)
      WHEN 'employee' THEN CONCAT('employee:', employee_id)
      ELSE CONCAT('id:', id)
    END";

    // get records (no duplicates)
    $totalEntered = (clone $baseQuery)
      ->where('direction', 'in')
      ->selectRaw("COUNT(DISTINCT CONCAT({$personKeySql}, '-', DATE(scanned_at))) as cnt")
      ->value('cnt');

    $totalExited = (clone $baseQuery)
      ->where('direction', 'out')
      ->selectRaw("COUNT(DISTINCT CONCAT({$personKeySql}, '-', DATE(scanned_at))) as cnt")
      ->value('cnt');

    // build unified log rows (for present/absent/late)
    [$allRows, $statusCounts] = $this->buildLogRowsAndCounts(
      $personType,
      $start,
      $end,
      $allowedStatuses,
      $statusTab,
      $period,
    );

    $filteredRows = $allRows;

    // get filtered rows if a tab is selected
    if ($statusTab !== null) {
      $filteredRows = $filteredRows->filter(fn(array $row) => $row['attendance_status'] === $statusTab);
    }

    // get filtered rows if search query exists
    if ($search !== '') {
      $needle = mb_strtolower($search);
      $filteredRows = $filteredRows->filter(function (array $row) use ($needle) {
        return str_contains(mb_strtolower($row['name']), $needle)
          || str_contains(mb_strtolower($row['code']), $needle)
          || str_contains(mb_strtolower($row['group']), $needle);
      });
    }

    $sortedRows = $filteredRows->sortBy(function (array $row) use ($sortBy) {
      return match ($sortBy) {
        'code' => $row['code'],
        'group' => $row['group'],
        'entered' => $row['entered_sort'] ?? '9999-99-99 99:99:99',
        'exited' => $row['exited_sort'] ?? '9999-99-99 99:99:99',
        default => $row['name'],
      };
    }, SORT_REGULAR, $sortDir === 'desc')->values();

    // 8 logs per table page; change if necessary
    $perPage = 8;
    $currentPage = max(1, (int) $request->query('page', 1));
    $paginated = new LengthAwarePaginator(
      $sortedRows->forPage($currentPage, $perPage)->values(),
      $sortedRows->count(),
      $perPage,
      $currentPage,
      [
        'path' => $request->url(),
        'query' => $request->query(),
      ],
    );

    return Inertia::render('school-logs/index', [
      'viewer' => $viewer->for($request->user(), 'admin'),
      'filters' => [
        'period' => $period,
        'date' => $anchor->toDateString(),
        'person_type' => $personType,
        'status_tab' => $statusTab,
        'search' => $search,
        'sort_by' => $sortBy,
        'sort_dir' => $sortDir,
      ],
      'stats' => [
        'entered' => $totalEntered,
        'exited' => $totalExited,
        'dateLabel' => $dateLabel,
        'present' => $statusCounts['present'],
        'absent' => $statusCounts['absent'],
        'late' => $statusCounts['late'],
      ],
      'logs' => [
        'data' => $paginated->items(),
        'current_page' => $paginated->currentPage(),
        'last_page' => $paginated->lastPage(),
        'total' => $paginated->total(),
        'per_page' => $paginated->perPage()
      ],
    ]);
  }

  /**
   * @return array{0: Collection<int, array<string, mixed>>, 1: array{present: int, absent: int, late: int}}
   */
  private function buildLogRowsAndCounts(
    string $personType,
    Carbon $start,
    Carbon $end,
    array $allowedStatuses,
    ?string $statusTab = null,
    string $period = 'daily',
  ): array {
    $events = DB::table('gate_events')
      ->whereIn('status', $allowedStatuses)
      ->where('scanned_at', '>=', $start)
      ->where('scanned_at', '<', $end->copy()->addSecond())
      ->orderBy('scanned_at')
      ->get();

    // sms notif handler
    $smsByEventId = collect();
    if (Schema::hasTable('sms_notifications')) {
      $smsByEventId = DB::table('sms_notifications')
        ->whereIn('gate_event_id', $events->pluck('id')->all())
        ->orderByDesc('id')
        ->get()
        ->keyBy('gate_event_id');
    }

    // exemption label lookup
    $exemptionNamesById = collect();
    $exemptionIds = $events->pluck('exemption_id')->filter()->unique()->all();
    if (!empty($exemptionIds) && Schema::hasTable('exemptions') && Schema::hasTable('exemption_types')) {
      $exemptionNamesById = DB::table('exemptions')
        ->join('exemption_types', 'exemption_types.id', '=', 'exemptions.exemption_type_id')
        ->whereIn('exemptions.id', $exemptionIds)
        ->pluck('exemption_types.name', 'exemptions.id');
    }

    // guard lookup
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

    $formatName = function (?string $last, ?string $first, ?string $middle, ?string $suffix): string {
      $lastPart = trim((string) $last) . ($suffix ? ' ' . trim($suffix) : '');
      $given = trim(trim((string) $first) . ' ' . trim((string) $middle)) . '.';
      return trim($lastPart . ($given !== '' ? ', ' . $given : ''));
    };

    // group scans by person + calendar day so each row reflects a person entry/exit that day
    $groupedScans = [];
    foreach ($events as $ev) {
      if ($personType === 'students' && $ev->person_type !== 'student') {
        continue;
      }
      if ($personType === 'visitors' && $ev->person_type !== 'visitor') {
        continue;
      }
      if ($personType === 'faculty' && $ev->person_type !== 'faculty') {
        continue;
      }
      if ($personType === 'employees' && $ev->person_type !== 'employee') {
        continue;
      }
      if ($personType === 'all' && !in_array($ev->person_type, ['student', 'visitor', 'faculty', 'employee'], true)) {
        continue;
      }

      $scannedAt = Carbon::parse($ev->scanned_at, config('app.timezone'));
      $dayKey = $scannedAt->toDateString();

      $personKey = match ($ev->person_type) {
        'student' => "student:{$ev->student_id}",
        'visitor' => "visitor:" . ($ev->visitor_name ?? $ev->id),
        'faculty' => "faculty:{$ev->faculty_id}",
        'employee' => "employee:{$ev->employee_id}",
        default => "event:{$ev->id}",
      };

      $compositeKey = "{$personKey}|{$dayKey}";

      // sms handler variables
      $smsRow = $smsByEventId->get($ev->id);
      $smsStatus = $smsRow ? ucfirst((string) $smsRow->status) : 'None';
      $decidedByName = $ev->guard_user_id && $guardNamesById->has($ev->guard_user_id)
        ? $guardNamesById->get($ev->guard_user_id)
        : ($ev->decided_by ? ucfirst((string) $ev->decided_by) : 'System');

      // info for row modal
      $detailSnapshot = [
        'event_id' => (int) $ev->id,
        'direction' => $ev->direction,
        'status' => $ev->status,
        'is_flagged' => str_contains((string) $ev->status, 'flagged'),
        'time_label' => $scannedAt->format('g:i A'),
        'scan_attempts' => ((int) ($ev->scan_attempts ?? 1)),
        'uniform_status' => $ev->uniform_status,
        'uniform_confidence' => $ev->uniform_confidence !== null ? (float) $ev->uniform_confidence : null,
        'exemption_label' => $ev->exemption_id
          ? ($exemptionNamesById->get($ev->exemption_id) ?? "Exemption #{$ev->exemption_id}")
          : "None",
        'sms_status' => $smsStatus,
        'decided_by_label' => $decidedByName,
        'stored_attendance_status' => $ev->attendance_status ?? null,
        'is_event_entry' => ! empty($ev->event_id),
      ];

      if (!isset($groupedScans[$compositeKey])) {
        $groupedScans[$compositeKey] = [
          'person_type' => $ev->person_type,
          'person_id' => match ($ev->person_type) {
            'student' => (int) $ev->student_id,
            'faculty' => (int) $ev->faculty_id,
            'employee' => (int) $ev->employee_id,
            default => null,
          },
          'visitor_name' => $ev->visitor_name,
          'day' => $dayKey,
          'first_in' => null,
          'last_out' => null,
        ];
      }

      if ($ev->direction === 'in' && $groupedScans[$compositeKey]['first_in'] === null) {
        $groupedScans[$compositeKey]['first_in'] = $scannedAt;
        $groupedScans[$compositeKey]['primary_detail'] = $detailSnapshot;
      }

      if ($ev->direction === 'out') {
        $groupedScans[$compositeKey]['last_out'] = $scannedAt;
        if ($groupedScans[$compositeKey]['first_in'] === null) {
          $groupedScans[$compositeKey]['primary_detail'] = $detailSnapshot;
        }
      }
    }

    $studentsById = DB::table('students')->get()->keyBy('id');
    $facultiesById = DB::table('faculties')->get()->keyBy('id');
    $employeesById = DB::table('employees')->get()->keyBy('id');
    $sectionsById = DB::table('sections')->pluck('name', 'id');
    $programsById = DB::table('programs')->pluck('code', 'id');
    $sectionMetaById = DB::table('sections')
      ->select('id', 'name', 'level', 'program_id')
      ->get()
      ->keyBy('id');

    // preload scheds for quick lookup later
    $acadSchedules = DB::table('schedules_acad')
      ->join('classes', 'classes.id', '=', 'schedules_acad.class_id')
      ->select(
        'classes.section_id',
        'classes.faculty_id',
        'schedules_acad.day_of_week', // 1-7; 1 = Monday, 7 = Sunday
        'schedules_acad.start_time',
        "schedules_acad.grace_minutes",
      )
      ->get();

    $empSchedules = DB::table('schedules_emp')
      // only fetch active employee schedules
      ->where('is_active', true)
      ->get()
      ->keyBy(fn($s) => "{$s->employee_id}|{$s->day_of_week}");

    $evaluateSchedule = function (
      string $type,
      ?int $id,
      ?int $sectionId,
      Carbon $dayCarbon,
      ?Carbon $firstIn
    ) use ($acadSchedules, $empSchedules): ?string {
      $isoDay = $dayCarbon->dayOfWeekIso; // 1-7; 1 = Monday, 7 = Sunday
      $deadline = null;

      if ($type === 'student' && $sectionId) {
        $matching = $acadSchedules->filter(
          fn($s) => (int) $s->section_id === $sectionId && (int) $s->day_of_week === $isoDay,
        );
        $earliest = $matching->sortBy('start_time')->first();
        if ($earliest) {
          $deadline = Carbon::parse($dayCarbon->toDateString() . ' ' . $earliest->start_time, config('app.timezone'))
            ->addMinutes((int) $earliest->grace_minutes);
        }
      } elseif ($type === 'faculty' && $id) {
        $matching = $acadSchedules->filter(
          fn($s) => (int) $s->faculty_id === $id && (int) $s->day_of_week === $isoDay,
        );
        $earliest = $matching->sortBy('start_time')->first();
        if ($earliest) {
          $deadline = Carbon::parse($dayCarbon->toDateString() . ' ' . $earliest->start_time, config('app.timezone'))
            ->addMinutes((int) $earliest->grace_minutes);
        }
      } elseif ($type === 'employee' && $id) {
        $shift = $empSchedules->get("{$id}|{$isoDay}");
        if ($shift) {
          $deadline = Carbon::parse($dayCarbon->toDateString() . ' ' . $shift->start_time, config('app.timezone'))
            ->addMinutes((int) $shift->grace_minutes);
        }
      }

      // no schedule on day = not counted as present/absent/late
      if ($deadline === null) {
        return null;
      }

      if ($firstIn === null) {
        return 'absent';
      }

      return $firstIn->lte($deadline) ? 'present' : 'late';
    };

    $counts = ['present' => 0, 'absent' => 0, 'late' => 0];
    $rows = collect();

    foreach ($groupedScans as $key => $item) {
      $dayCarbon = Carbon::parse($item['day'], config('app.timezone'));
      $firstIn = $item['first_in'];
      $lastOut = $item['last_out'];
      $detail = $item['primary_detail'];

      $name = '---';
      $code = '---';
      $group = '---';
      $sectionId = null;
      $modalTitle = 'Entry Log';
      $codeLabel = "ID";

      if ($item['person_type'] === 'student' && $item['person_id']) {
        $st = $studentsById->get($item['person_id']);

        if ($st) {
          $sec = $sectionMetaById->get($st->section_id);

          if (!$sec) {
            $group = "Section #{$st->section_id}";
          } else {
            $levelLabel = ucwords(str_replace('_', " ", (string) $sec->level));
            $sectionName = trim((string) $sec->name);
            $programCode = $sec->program_id ? trim((string) ($programsById[$sec->program_id] ?? '')) : '';

            if (strtolower((string) $sec->level) === 'college' && $programCode !== '') {
              $group = "{$levelLabel} - {$programCode}{$sectionName}";
            } else {
              $group = $sectionName !== '' ? "{$levelLabel} - {$sectionName}" : $levelLabel;
            }
          }

          $name = $formatName($st->last_name, $st->first_name, $st->middle_name, $st->suffix);
          $code = $st->student_number;
          $sectionId = (int) $st->section_id;
          $modalTitle = 'Student Entry Log';
          $codeLabel = 'Student Number';
        }
      } elseif ($item['person_type'] === 'faculty' && $item['person_id']) {
        $fac = $facultiesById->get($item['person_id']);
        if ($fac) {
          $name = $formatName($fac->last_name, $fac->first_name, $fac->middle_name, $fac->suffix);
          $code = $fac->employee_no;
          $group = 'Faculty';
          $modalTitle = 'Faculty Entry Log';
          $codeLabel = 'Employee Number';
        }
      } elseif ($item['person_type'] === 'employee' && $item['person_id']) {
        $emp = $employeesById->get($item['person_id']);
        if ($emp) {
          $name = $formatName($emp->last_name, $emp->first_name, $emp->middle_name, $emp->suffix);
          $code = $emp->employee_no;
          $group = $emp->office ?? 'Employee';
          $modalTitle = 'Employee Entry Log';
          $codeLabel = 'Employee Number';
        }
      } elseif ($item['person_type'] === 'visitor') {
        $name = $item['visitor_name'] ?? 'Visitor';
        $code = 'VISITOR';
        $group = 'Visitor';
        $modalTitle = 'Visitor Entry Log';
        $codeLabel = 'Pass Type';
      }

      // if marked with attendance flag, use that (mapping Gate's 'on_time' -> 'present')
      // if not, event entries count as present on campus without schedule lateness; regular logs evaluate schedule
      $storedStatus = $detail['stored_attendance_status'];
      if ($storedStatus === 'on_time') {
        $attStatus = 'present';
      } elseif (in_array($storedStatus, ['present', 'absent', 'late'], true)) {
        $attStatus = $storedStatus;
      } elseif (!empty($detail['is_event_entry']) && $item['person_type'] !== 'visitor') {
        $attStatus = 'present';
      } else {
        $attStatus = $evaluateSchedule(
          $item['person_type'],
          $item['person_id'],
          $sectionId,
          $dayCarbon,
          $firstIn,
        );
      }

      if ($attStatus !== null) {
        $counts[$attStatus]++;
      }

      $rows->push([
        'id' => $key,
        'name' => $name,
        'code' => $code,
        'group' => $group,
        'entered' => $firstIn ? $firstIn->format('g:i A') : '---',
        'exited' => $lastOut ? $lastOut->format('g:i A') : '---',
        'entered_date' => ($period !== 'daily' && $firstIn) ? $firstIn->format('M j') : null,
        'exited_date' => ($period !== 'daily' && $lastOut) ? $lastOut->format('M j') : null,
        'entered_sort' => $firstIn ? $firstIn->format('Y-m-d H:i:s') : null,
        'exited_sort' => $lastOut ? $lastOut->format('Y-m-d H:i:s') : null,
        'attendance_status' => $attStatus,
        'detail' => [
          'modal_title' => $modalTitle,
          'code_label' => $codeLabel,
          'time_label' => $detail['time_label'],
          'scan_attempts' => $detail['scan_attempts'],
          'uniform_status' => $detail['uniform_status'],
          'uniform_confidence' => $detail['uniform_confidence'],
          'exemption_label' => $detail['exemption_label'],
          'sms_status' => $detail['sms_status'],
          'is_flagged' => $detail['is_flagged'],
          'decided_by_label' => $detail['decided_by_label'],
        ]
      ]);
    }

    // include absences (no scan in day and time scheduled)
    if ($personType === 'students') {
      $seenStudentDays = collect($groupedScans)
        ->filter(fn($g) => $g['person_type'] === 'student')
        ->map(fn($g) => "{$g['person_id']}|{$g['day']}")
        ->flip();

      foreach ($this->daysInRange($start, $end) as $dayCarbon) {
        $isoDay = $dayCarbon->dayOfWeekIso;
        $scheduledSectionIds = $acadSchedules
          ->filter(fn($s) => (int) $s->day_of_week === $isoDay && $s->section_id !== null)
          ->pluck('section_id')
          ->map(fn($id) => (int) $id)
          ->unique();

        foreach ($studentsById as $st) {
          if (!$scheduledSectionIds->contains((int) $st->section_id)) {
            continue;
          }
          $dayKey = $dayCarbon->toDateString();
          if ($seenStudentDays->has("{$st->id}|{$dayKey}")) {
            continue;
          }

          $sec = $sectionMetaById->get($st->section_id);

          if (!$sec) {
            $group = "Section #{$st->section_id}";
          } else {
            $levelLabel = ucwords(str_replace('_', " ", (string) $sec->level));
            $sectionName = trim((string) $sec->name);
            $programCode = $sec->program_id ? trim((string) ($programsById[$sec->program_id] ?? '')) : '';

            if (strtolower((string) $sec->level) === 'college' && $programCode !== '') {
              $group = "{$levelLabel} - {$programCode}{$sectionName}";
            } else {
              $group = $sectionName !== '' ? "{$levelLabel} - {$sectionName}" : $levelLabel;
            }
          }


          $counts['absent']++;
          if ($statusTab === 'absent') {
            $absentDate = $period !== 'daily' ? $dayCarbon->format('M j') : null;

            $rows->push([
              'id' => "absent:student:{$st->id}|{$dayKey}",
              'name' => $formatName($st->last_name, $st->first_name, $st->middle_name, $st->suffix),
              'code' => $st->student_number,
              'group' => $group,
              'entered' => '---',
              'exited' => "---",
              'entered_date' => $absentDate,
              'exited_date' => $absentDate,
              'entered_sort' => null,
              'exited_sort' => null,
              'attendance_status' => 'absent',
              'detail' => null,
            ]);
          }
        }
      }
    } elseif ($personType === 'faculty') {
      $seenFacDays = collect($groupedScans)
        ->filter(fn($g) => $g['person_type'] === 'faculty')
        ->map(fn($g) => "{$g['person_id']}|{$g['day']}")
        ->flip();

      foreach ($this->daysInRange($start, $end) as $dayCarbon) {
        $isoDay = $dayCarbon->dayOfWeekIso;
        $scheduledFacIds = $acadSchedules
          ->filter(fn($s) => (int) $s->day_of_week === $isoDay && $s->faculty_id !== null)
          ->pluck('faculty_id')
          ->map(fn($id) => (int) $id)
          ->unique();

        foreach ($facultiesById as $fac) {
          if (!$scheduledFacIds->contains((int) $fac->id)) {
            continue;
          }
          $dayKey = $dayCarbon->toDateString();
          if ($seenFacDays->has("{$fac->id}|{$dayKey}")) {
            continue;
          }

          $counts['absent']++;
          if ($statusTab === 'absent') {
            $absentDate = $period !== 'daily' ? $dayCarbon->format('M j') : null;

            $rows->push([
              'id' => "absent:faculty:{$fac->id}|{$dayKey}",
              'name' => $formatName($fac->last_name, $fac->first_name, $fac->middle_name, $fac->suffix),
              'code' => $fac->employee_no,
              'group' => 'Faculty',
              'entered' => '---',
              'exited' => "---",
              'entered_date' => $absentDate,
              'exited_date' => $absentDate,
              'entered_sort' => null,
              'exited_sort' => null,
              'attendance_status' => 'absent',
              'detail' => null,
            ]);
          }
        }
      }
    } elseif ($personType === 'employees') {
      $seenEmpDays = collect($groupedScans)
        ->filter(fn($g) => $g['person_type'] === 'employee')
        ->map(fn($g) => "{$g['person_id']}|{$g['day']}")
        ->flip();

      foreach ($this->daysInRange($start, $end) as $dayCarbon) {
        $isoDay = $dayCarbon->dayOfWeekIso;
        foreach ($employeesById as $emp) {
          if (!$empSchedules->has("{$emp->id}|{$isoDay}")) {
            continue;
          }
          $dayKey = $dayCarbon->toDateString();
          if ($seenEmpDays->has("{$emp->id}|{$dayKey}")) {
            continue;
          }

          $counts['absent']++;
          if ($statusTab === 'absent') {
            $absentDate = $period !== 'daily' ? $dayCarbon->format('M j') : null;

            $rows->push([
              'id' => "absent:employee:{$emp->id}|{$dayKey}",
              'name' => $formatName($emp->last_name, $emp->first_name, $emp->middle_name, $emp->suffix),
              'code' => $emp->employee_no,
              'group' => $emp->office ?? 'Employee',
              'entered' => '---',
              'exited' => "---",
              'entered_date' => $absentDate,
              'exited_date' => $absentDate,
              'entered_sort' => null,
              'exited_sort' => null,
              'attendance_status' => 'absent',
              'detail' => null,
            ]);
          }
        }
      }
    }

    return [$rows, $counts];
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
