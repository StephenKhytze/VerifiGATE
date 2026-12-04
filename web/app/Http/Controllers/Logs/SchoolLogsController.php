<?php
namespace App\Http\Controllers\Logs;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class SchoolLogsController extends Controller
{
  public function index(Request $request): Response
  {
    // TODO: Add admin role check once the accounts module defines how roles work
    // if ($request->user()->role !== 'admin') { abort(403); }

    $period = in_array($request->query('period'), ['daily', 'weekly', 'monthly'], true)
      ? $request->query('period')
      : 'daily';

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

      // only fetch logs that were actually allowed to enter campus
      $allowedStatuses = ['approved', 'approved_flagged_uniform'];

      // get types of people
      $personType = in_array(
        $request->query('person_type'),
        ['students', 'visitors', 'faculty', 'employees', 'all'],
        true
      )
        ? $request->query(('person_type'))
        : 'students';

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

      // NOTE: this is making the assumption that the exit scans will return "out" in the direction column
      $totalExited = (clone $baseQuery)
        ->where('direction', 'out')
        ->selectRaw("COUNT(DISTINCT CONCAT({$personKeySql}, '-', DATE(scanned_at))) as cnt")
        ->value('cnt');

      return Inertia::render('school-logs/index', [
        'filters' => [
          'period' => $period,
          'date' => $anchor->toDateString(),
          'person_type' => $personType,
        ],
        'stats' => [
          'entered' => $totalEntered,
          'exited' => $totalExited,
          'dateLabel' => $dateLabel,
        ],
      ]);
  }
}