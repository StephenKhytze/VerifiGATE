<?php

namespace App\Services\IdScan;

use App\Enums\Gate\GateStatus;
use App\Enums\Gate\PersonType;
use App\Models\GateEvent;
use Illuminate\Support\Facades\Cache;
use App\Enums\Gate\SmsStatus;
use App\Models\SmsNotification;
use App\Enums\Gate\DecidedBy;
use App\Enums\Gate\FlagReason;

final class GateState
{
    private const RESULT_SECONDS = 6;       // how long a finished result stays on screen
    private const GUARD_PENDING_MINUTES = 10;
    private const STUDENT_PENDING_MINUTES = 2;
    private const SIGNAL_SECONDS = 15;

    public function __construct(private GatePresenter $presenter, private ScanAttendanceSetting $attendance)
    {
    }

    /** Data for the guard's screen. */
    public function guard(): array
    {
        $decided = GateEvent::with(GatePresenter::with())
            ->where('status', '!=', GateStatus::Pending->value)
            ->where('decided_at', '>=', now()->subSeconds(self::RESULT_SECONDS))
            ->latest('decided_at')->first();

        $pendingQuery = GateEvent::with(GatePresenter::with())
            ->where('status', GateStatus::Pending->value)
            ->where('scanned_at', '>=', now()->subMinutes(self::GUARD_PENDING_MINUTES));

        $current = $decided ?? (clone $pendingQuery)->oldest('scanned_at')->first();

        return [
            'mode' => $decided ? 'result' : ($current ? 'review' : 'idle'),
            'current' => $current ? $this->presenter->guardCard($current) : null,
            'pending_count' => (clone $pendingQuery)->count(),
            'important' => $this->important(),
            'recent' => GateEvent::with(GatePresenter::with())
                ->latest('scanned_at')->limit(30)->get()
                ->map(fn ($e) => $this->presenter->logCard($e))->values()->all(),
            'attendance' => ['mode' => $this->attendance->current()->value, 'toggle' => $this->attendance->enabled()],
        ];
    }

    /**
     * Alerts for today only: SMS problems, and wrong IDs the system flagged.
     * Skipped SMS rows are a label on the guard card, never an alert.
     */
    private function important(): array
    {
        $cfg = config('verifigate.notifications');

        // "Today" starts at midnight school time, converted to the app time zone
        $todayStart = now($cfg['timezone'])->startOfDay()->setTimezone(config('app.timezone'));
        $unsentBefore = now()->subMinutes($cfg['unsent_after_minutes']);
        $unconfirmedBefore = now()->subMinutes($cfg['unconfirmed_after_minutes']);
        $limit = (int) $cfg['important_limit'];

        $sms = SmsNotification::with('gateEvent.student')
            ->where('created_at', '>=', $todayStart)
            ->where(function ($q) use ($unsentBefore, $unconfirmedBefore) {
                $q->where('status', SmsStatus::Failed->value)
                    ->orWhere(fn ($w) => $w->where('status', SmsStatus::Pending->value)
                        ->where('created_at', '<', $unsentBefore))
                    ->orWhere(fn ($w) => $w->where('status', SmsStatus::Sent->value)
                        ->where('sent_at', '<', $unconfirmedBefore));
            })
            ->orderByDesc('id')
            ->get()
            ->unique('gate_event_id')
            ->take($limit)
            ->map(fn (SmsNotification $n) => [
                $n->created_at,
                $n->status === SmsStatus::Sent
                    ? $this->presenter->smsAlertCard($n->gateEvent, 'SMS Unconfirmed', 'clock')
                    : $this->presenter->smsAlertCard($n->gateEvent, 'SMS Unsent', 'x'),
            ]);

        $wrongIds = GateEvent::with(['student', 'faculty', 'employee'])
            ->where('status', GateStatus::Flagged->value)
            ->where('decided_by', DecidedBy::System->value)
            ->where('scanned_at', '>=', $todayStart)
            ->whereHas('flags', fn ($q) => $q->where('reason', FlagReason::NonSchoolId->value))
            ->latest('scanned_at')
            ->limit($limit)
            ->get()
            ->map(fn (GateEvent $e) => [$e->scanned_at, $this->presenter->wrongIdAlertCard($e)]);

        return $sms->concat($wrongIds)
            ->sortByDesc(fn (array $x) => $x[0]->getTimestamp())
            ->take($limit)
            ->map(fn (array $x) => $x[1])
            ->values()
            ->all();
    }

    /** Data for the student-facing screen. Never includes flag reasons. */
    public function screen(): array
    {
        $e = $this->screenEvent();

        if ($e) {
            $kind = match (true) {
                $e->status === GateStatus::Pending => 'scanning',
                $e->status === GateStatus::Flagged => 'flagged',
                $e->person_type === PersonType::Visitor => 'visitor_welcome',
                default => 'welcome',
            };
            $shown = in_array($kind, ['welcome', 'visitor_welcome'], true);
            $person = $e->student ?? $e->faculty ?? $e->employee;

            return [
                'screen' => $kind,
                'given_names' => $kind === 'welcome' ? $person?->first_name : null,
                'time' => $shown ? ($e->decided_at ?? $e->scanned_at)->format('g:ia') : null,
            ];
        }

        $signal = Cache::get('gate.signal');
        if ($signal && $signal['state'] === 'card' && now()->timestamp - $signal['at'] <= self::SIGNAL_SECONDS) {
            return ['screen' => 'scanning', 'given_names' => null, 'time' => null];
        }

        return ['screen' => 'idle', 'given_names' => null, 'time' => null];
    }

    private function screenEvent(): ?GateEvent
    {
        $decided = GateEvent::with(['student', 'faculty', 'employee'])
            ->where('status', '!=', GateStatus::Pending->value)
            ->where('decided_at', '>=', now()->subSeconds(self::RESULT_SECONDS))
            ->latest('decided_at')->first();

        $pending = GateEvent::with(['student', 'faculty', 'employee'])
            ->where('status', GateStatus::Pending->value)
            ->where('scanned_at', '>=', now()->subMinutes(self::STUDENT_PENDING_MINUTES))
            ->latest('scanned_at')->first();

        if ($decided && $pending) {
            return $decided->decided_at->gte($pending->scanned_at) ? $decided : $pending;
        }

        return $decided ?? $pending;
    }
}
