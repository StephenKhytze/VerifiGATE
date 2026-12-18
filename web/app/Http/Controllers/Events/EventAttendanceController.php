<?php

namespace App\Http\Controllers\Events;

use App\Enums\Accounts\AccountType;
use App\Http\Controllers\Controller;
use App\Services\Accounts\ViewerPresenter;
use App\Services\Events\EventAttendanceService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Faculty Event Attendance view & CSV export (/events/attendance).
 * Delegates queries to EventAttendanceService; intentionally shows all participants (no class scoping).
 */
class EventAttendanceController extends Controller
{
    /** Render live attendees for the active event, or expandable archived events when idle. */
    public function index(Request $request, EventAttendanceService $service, ViewerPresenter $viewer): Response
    {
        $user = $request->user();
        $role = $user->account_type === AccountType::Admin ? 'admin' : 'faculty';

        $search = trim((string) $request->query('search', ''));
        $sortBy = in_array($request->query('sort_by'), ['name', 'student_number', 'department', 'entry_time', 'exit_time'], true)
            ? (string) $request->query('sort_by')
            : 'name';
        $sortDir = $request->query('sort_dir') === 'desc' ? 'desc' : 'asc';

        return Inertia::render('events/attendance', [
            'viewer' => $viewer->for($user, $role),
            ...$service->pagePayload($search, $sortBy, $sortDir),
        ]);
    }

    public function export(Request $request, EventAttendanceService $service): StreamedResponse
    {
        $eventId = $request->query('event_id');
        $search = trim((string) $request->query('search', ''));
        $sortBy = in_array($request->query('sort_by'), ['name', 'student_number', 'department', 'entry_time', 'exit_time'], true)
            ? (string) $request->query('sort_by')
            : 'name';
        $sortDir = $request->query('sort_dir') === 'desc' ? 'desc' : 'asc';

        return $service->exportCsv(
            eventId: is_numeric($eventId) ? (int) $eventId : null,
            search: $search,
            sortBy: $sortBy,
            sortDir: $sortDir,
        );
    }
}
