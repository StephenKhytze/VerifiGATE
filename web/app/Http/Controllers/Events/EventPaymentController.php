<?php

namespace App\Http\Controllers\Events;

use App\Http\Controllers\Controller;
use App\Http\Requests\Events\MarkEventPaymentsRequest;
use App\Models\Event;
use App\Services\Events\EventManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EventPaymentController extends Controller
{
    public function index(Request $request, Event $event, EventManagementService $service): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $status = in_array($request->query('status'), ['all', 'paid', 'unpaid'], true)
            ? (string) $request->query('status')
            : 'all';
        $perPage = min(50, max(5, (int) $request->query('per_page', 15)));

        return response()->json($service->paymentsPage($event, $search, $status, $perPage));
    }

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
