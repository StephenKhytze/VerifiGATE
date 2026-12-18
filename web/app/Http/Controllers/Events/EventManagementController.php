<?php

namespace App\Http\Controllers\Events;

use App\Enums\Accounts\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Events\StoreEventRequest;
use App\Http\Requests\Events\UpdateEventRequest;
use App\Models\Event;
use App\Services\Accounts\ViewerPresenter;
use App\Services\Events\EventManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin Event Management controller (/events).
 * Business logic lives in EventManagementService; routes are defined in web/routes/events.php.
 */
class EventManagementController extends Controller
{
    public function index(Request $request, EventManagementService $service, ViewerPresenter $viewer): Response
    {
        $user = $request->user();
        $canManage = $user->hasPermission(Permission::ManageEvents);
        $canMarkPayment = $user->hasPermission(Permission::MarkEventPayment);

        abort_unless($canManage || $canMarkPayment, 403);

        return Inertia::render('events/index', [
            'viewer' => $viewer->for($user, 'admin'),
            ...$service->pagePayload($canMarkPayment),
        ]);
    }

    /** Read-only JSON event feed for Student Management teammate. */
    public function feed(EventManagementService $service): JsonResponse
    {
        return response()->json(['events' => $service->feed()]);
    }

    /** Detect schedule overlaps in real time and explain which event wins at the gate. */
    public function overlaps(Request $request, EventManagementService $service): JsonResponse
    {
        $data = $request->validate([
            'event_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['nullable', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'end_time' => ['nullable', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'ignore_id' => ['nullable', 'integer'],
            'name' => ['nullable', 'string', 'max:150'],
            'requires_ticket' => ['nullable', 'boolean'],
            'event_type' => ['nullable', 'in:major,department'],
        ]);

        return response()->json($service->overlapWarning(
            eventDate: $data['event_date'],
            startTime: $data['start_time'] ?? null,
            endTime: $data['end_time'] ?? null,
            ignoreId: isset($data['ignore_id']) ? (int) $data['ignore_id'] : null,
            candidate: [
                'name' => $data['name'] ?? null,
                'requires_ticket' => (bool) ($data['requires_ticket'] ?? false),
                'event_type' => $data['event_type'] ?? 'department',
            ],
        ));
    }

    public function store(StoreEventRequest $request, EventManagementService $service): RedirectResponse
    {
        $service->create($request->user(), $request->validated(), $request->file('letter'));

        return back();
    }

    public function update(UpdateEventRequest $request, Event $event, EventManagementService $service): RedirectResponse
    {
        $service->update($event, $request->validated(), $request->file('letter'));

        return back();
    }

    /** Cancel and archive an event without deleting existing gate_events history. */
    public function cancel(Event $event, EventManagementService $service): RedirectResponse
    {
        $service->cancel($event);

        return back();
    }

    public function destroy(Event $event, EventManagementService $service): RedirectResponse
    {
        $service->delete($event);

        return back();
    }

    /** Stream an event's private approval letter from storage/app/private (never public disk). */
    public function letter(Event $event): StreamedResponse
    {
        abort_if(
            ! $event->letter_path || ! Storage::disk(EventManagementService::LETTER_DISK)->exists($event->letter_path),
            404,
        );

        return Storage::disk(EventManagementService::LETTER_DISK)->response(
            $event->letter_path,
            $event->letter_name ?? basename($event->letter_path),
        );
    }
}
