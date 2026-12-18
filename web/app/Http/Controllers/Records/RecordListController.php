<?php

namespace App\Http\Controllers\Records;

use App\Http\Controllers\Controller;
use App\Services\Accounts\ViewerPresenter;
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

    // search handler
    $search = trim((string) $request->query('search', ''));

    // sort handler
    $allowedSortColumns = $tab === 'violations'
      ? ['name', 'code', 'violation', 'scanned_at']
      : ['name', 'code', 'present', 'absent', 'late'];

    $defaultSortBy = $tab === 'violations' ? 'scanned_at' : 'name';
    $defaultSortDir = $tab === 'violations' ? 'desc' : 'asc';

    $sortBy = in_array($request->query('sort_by'), $allowedSortColumns, true)
      ? $request->query('sort_by')
      : $defaultSortBy;

    $sortDir = in_array($request->query('sort_dir'), ['asc', 'desc'], true)
      ? $request->query('sort_dir')
      :$defaultSortDir;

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
      ? $this->violationRows($start, $end, $personType, $search)
      : $this->attendanceSummaryRows($start, $end, $personType, $search);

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

    return Inertia::render('record-list/index', [
      'viewer' => $viewer->for($request->user()),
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
    ]);
  }

  private function attendanceSummaryRows(Carbon $start, Carbon $end, string $personType, string $search)
  {
    $hasAttendanceCol = Schema::hasColumn('gate_events', 'attendance_status');

    $eventsQuery = DB::table('gate_events')
      ->whereNotNull('student_id')
      ->where('direction', 'in')
      ->whereIn('status', ['approved', 'approved_flagged_uniform', 'flagged'])
      ->where('scanned_at', '>=', $start)
      ->where('scanned_at', '<', $end->copy()->addSecond());

    // update query based on person type
    match ($personType) {
      'faculty' => $eventsQuery->where('person_type', 'faculty')->whereNotNull('faculty_id'),
      'employees' => $eventsQuery->where('person_type', 'employee')->whereNotNull('employee_id'),
      'all' => $eventsQuery->whereIn('person_type', ['student', 'faculty', 'employee']),
      default => $eventsQuery->where('person_type', 'student')->whereNotNull('student_id'),
    };

    $events = $eventsQuery->get();

    $people = collect();

    // students
    if (in_array($personType, ['students', 'all'], true)) {
      foreach (DB::table('students')->orderBy('last_name')->orderBy('first_name')->get() as $st) {
        $people->push([
          'key' => "student:{$st->id}",
          'person_type' => 'student',
          'person_id' => (int) $st->id,
          'name' => trim($st->last_name . ', ' . $st->first_name . ($st->middle_name ? ' ' . $st->middle_name . '.' : '')),
          'code' => $st->student_number,
        ]);
      }
    }

    // faculty
    if (in_array($personType, ['faculty', 'all'], true) && Schema::hasTable('faculties')) {
      foreach (DB::table('faculties')->orderBy('last_name')->orderBy('first_name')->get() as $fac) {
        $people->push([
          'key' => "faculty:{$fac->id}",
          'person_type' => 'faculty',
          'person_id' => (int) $fac->id,
          'name' => trim($fac->last_name . ', ' . $fac->first_name . ($fac->middle_name ? ' ' . $fac->middle_name . '.' : '')),
          'code' => $fac->employee_no ?? "FAC-{$fac->id}",
        ]);
      }
    }

    // employees
    if (in_array($personType, ['employees', 'all'], true) && Schema::hasTable('employees')) {
      foreach (DB::table('employees')->orderBy('last_name')->orderBy('first_name')->get() as $emp) {
        $people->push([
          'key' => "employee:{$emp->id}",
          'person_type' => 'employee',
          'person_id' => (int) $emp->id,
          'name' => trim($emp->last_name . ', ' . $emp->first_name . ($emp->middle_name ? ' ' . $emp->middle_name . '.' : '')),
          'code' => $emp->employee_no ?? "EMP-{$emp->id}",
        ]);
      }
    }

    $byPerson = [];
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
      $day = Carbon::parse($ev->scanned_at, config('app.timezone'))->toDateString();
      $status = $hasAttendanceCol && in_array($ev->attendance_status, ['present', 'late'], true)
        ? $ev->attendance_status
        : 'present';

      $byPerson[$key][$day] = ($byPerson[$key][$day] ?? 'present') === 'late'
        ? 'late'
        : $status;
    }

    $needle = mb_strtolower($search);

    return $people
      ->map(function (array $person) use ($byPerson) {
        $days = $byPerson[$person['key']] ?? [];

        return [
          'id' => $person['key'],
          'name' => $person['name'],
          'code' => $person['code'],
          'present' => collect($days)->filter(fn($s) => $s === 'present')->count(),
          'absent' => 0, // TODO: Add absences counter
          'late' => collect($days)->filter(fn($s) => $s === 'late')->count(),
        ];
      })
      ->filter(function (array $row) use ($needle) {
        if ($needle === '') {
          return true;
        }

        return str_contains(mb_strtolower($row['name']), $needle)
          || str_contains(mb_strtolower($row['code']), $needle);
      })
      ->values();
  }

  private function violationRows(Carbon $start, Carbon $end, string $personType, string $search)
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

    $rows = $query
      ->orderByDesc('gate_events.scanned_at')
      ->select([
        'gate_events.id',
        'gate_events.person_type',
        'gate_events.status',
        'gate_events.uniform_status',
        'gate_events.scanned_at',
        'students.student_number',
        'students.last_name as student_last_name',
        'students.first_name as student_first_name',
        'students.middle_name as student_middle_name',
        'faculties.employee_no as faculty_employee_no',
        'faculties.last_name as faculty_last_name',
        'faculties.first_name as faculty_first_name',
        'employees.employee_no as employee_employee_no',
        'employees.last_name as employee_last_name',
        'employees.first_name as employee_first_name',
      ])
      ->get()
      ->map(function ($ev) {
        [$name, $code] = match ($ev->person_type) {
          'faculty' => [
            trim(($ev->faculty_last_name ?? '') . ', ' . ($ev->faculty_first_name ?? ''), ', '),
            $ev->faculty_employee_no ?? 'FACULTY',
          ],
          'employee' => [
            trim(($ev->employee_last_name ?? '') . ', ' . ($ev->employee_first_name ?? ''), ', '),
            $ev->employee_employee_no ?? 'EMPLOYEE',
          ],
          default => [
            trim(($ev->student_last_name ?? '') . ', ' . ($ev->student_first_name ?? '') . " " . ($ev->student_middle_name) . '.'),
            $ev->student_number ?? 'STUDENT',
          ],
        };

        return [
          'id' => $ev->id,
          'name' => $name !== '' ? $name : 'Unknown',
          'code' => $code,
          'violation' => $ev->uniform_status === 'non_compliant' ? 'Uniform Non-Compliant' : 'Flagged Entry',
          'scanned_at' => Carbon::parse($ev->scanned_at, config('app.timezone'))->format('M j, g:i A')
        ];
      });

    if ($search === '') {
      return $rows->values();
    }

    $needle = mb_strtolower($search);

    return $rows->filter(
      fn($r) => str_contains(mb_strtolower($r['name']), $needle)
        || str_contains(mb_strtolower($r['code']), $needle)
        || str_contains(mb_strtolower($r['violation']), $needle)
    )->values();
  }
}
