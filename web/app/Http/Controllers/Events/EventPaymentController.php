<?php

namespace App\Http\Controllers\Events;

use App\Http\Controllers\Controller;
use App\Http\Requests\Events\MarkEventPaymentsRequest;
use App\Models\Event;
use App\Services\Events\EventManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Ticket payment status tracking for an event (/events/{event}/payments).
 * Protected by events.mark_payment; missing event_payments rows are treated as unpaid.
 */
class EventPaymentController extends Controller
{
    /** Return searchable, paginated students with their payment status for this event. */
    public function index(Request $request, Event $event, EventManagementService $service): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $status = in_array($request->query('status'), ['all', 'paid', 'unpaid'], true)
            ? (string) $request->query('status')
            : 'all';
        $perPage = min(50, max(5, (int) $request->query('per_page', 15)));

        return response()->json($service->paymentsPage($event, $search, $status, $perPage));
    }

    /** Record paid/unpaid status for one or many students, then return the refreshed page. */
    public function update(MarkEventPaymentsRequest $request, Event $event, EventManagementService $service): JsonResponse
    {
        $data = $request->validated();
        $service->markPayments(
            event: $event,
            actor: $request->user(),
            studentIds: array_map('intval', $data['student_ids']),
            isPaid: (bool) $data['is_paid'],
        );

        $search = trim((string) $request->query('search', ''));
        $status = in_array($request->query('status'), ['all', 'paid', 'unpaid'], true)
            ? (string) $request->query('status')
            : 'all';
        $perPage = min(50, max(5, (int) $request->query('per_page', 15)));

        return response()->json($service->paymentsPage($event, $search, $status, $perPage));
    }
}
