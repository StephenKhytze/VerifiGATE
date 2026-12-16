<?php

namespace App\Services\IdScan;

use App\Enums\Gate\DecidedBy;
use App\Enums\Gate\Direction;
use App\Enums\Gate\FlagReason;
use App\Enums\Gate\GateStatus;
use App\Enums\Gate\PersonType;
use App\Enums\Gate\UniformStatus;
use App\Enums\Gate\VerificationMethod;
use App\Models\Exemption;
use App\Models\GateEvent;
use App\Models\SchoolYear;
use App\Models\Student;
use Illuminate\Support\Facades\DB;
use App\Services\Notifications\EntryNotifier;

final class ScanProcessor
{
    public function __construct(
        private OcrClient $ocr,
        private IdentityMatcher $matcher,
        private ScanRouter $router,
        private UniformProvider $uniform,
        private PresenceService $presence,
        private EntryNotifier $notifier,
        private ScanAttendanceSetting $attendance,
    ) {
    }

    /**
     * @param int $attempt 1 = first try, 2 = automatic retry
     * @return array{result: string, event_id?: int}
     */
    public function process(string $jpeg, int $attempt): array
    {
        $started = hrtime(true);

        try {
            $ocr = $this->ocr->read($jpeg);
        } catch (OcrUnavailable) {
            return $this->finish(Identity::unknown([FlagReason::OcrUnavailable]), $attempt, $started);
        }

        $identity = $this->matcher->identify($ocr);

        // A card matched by number but missing the school text may just be a bad read: read once more first.
        // A National ID (idType is set) cannot gain the text, so it is flagged straight away.
        if ($identity->isWrongId() && $identity->idType === null && $attempt < 2) {
            return ['result' => 'retry'];
        }

        return $this->finish($identity, $attempt, $started);
    }

    private function finish(Identity $id, int $attempt, int $started): array
    {
        $column = GateEvent::personColumn($id->type);
        $personId = $id->model?->getKey();

        // Same person already waiting for the guard, or just flagged by the system as a wrong ID:
        // don't create a second event
        if ($column && $personId) {
            $duplicate = GateEvent::where($column, $personId)
                ->where('scanned_at', '>=', now()->subSeconds(config('verifigate.duplicate_window_seconds')))
                ->where(fn ($q) => $q
                    ->where('status', GateStatus::Pending->value)
                    ->orWhere(fn ($w) => $w
                        ->where('status', GateStatus::Flagged->value)
                        ->where('decided_by', DecidedBy::System->value)))
                ->first();
            if ($duplicate) {
                return ['result' => 'duplicate', 'event_id' => $duplicate->id];
            }
        }

        $isStudent = $id->type === PersonType::Student && !$id->isWrongId();   // true = uniform was checked
        [$decision, $uniform] = $this->evaluate($id);

        $event = DB::transaction(function () use ($id, $decision, $uniform, $isStudent, $column, $personId, $attempt, $started) {
            $decided = $decision->status !== GateStatus::Pending;   // approved by the system, or a wrong ID flagged by it

            $attrs = [
                'school_year_id' => SchoolYear::where('is_current', true)->firstOrFail()->id,
                'direction' => Direction::In,
                'person_type' => $id->type,
                'status' => $decision->status,
                'id_type' => $id->idType,
                'verification_method' => VerificationMethod::OcrAuto,
                'attendance_status' => $this->attendance->current(),
                'decided_by' => $decided ? DecidedBy::System : null,
                'decided_at' => $decided ? now() : null,
                'scan_attempts' => $attempt,
                'ocr_confidence' => $id->ocrConfidence,
                'match_score' => $id->nameScore,
                'uniform_status' => $isStudent ? $uniform->status : null,
                'uniform_confidence' => $isStudent ? $uniform->confidence : null,
                'exemption_id' => $decision->exemptionId,
                'scanned_at' => now(),
                'verify_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
            ];
            if ($column && $personId) {
                $attrs[$column] = $personId;
            }

            $event = GateEvent::create($attrs);
            foreach ($decision->flags as $flag) {
                $event->flags()->create(['reason' => $flag]);
            }

            return $event;
        });

        // D4: an unregistered visitor's name is shown to the guard but never saved in the database
        if ($id->type === PersonType::Visitor && !$personId && $id->visitorName) {
            VisitorNameCache::put($event->id, $id->visitorName);
        }

        $this->notifier->queueSafely($event);

        return ['result' => $event->status->value, 'event_id' => $event->id];
    }

    /** @return array{0: Decision, 1: UniformResult} */
    public function evaluate(Identity $id): array
    {
        $personId = $id->model?->getKey();
        $isStudent = $id->type === PersonType::Student;
        $student = ($isStudent && $id->model instanceof Student) ? $id->model : null;

        // A wrong ID is flagged whatever the uniform looks like, so the uniform check is skipped
        $checkUniform = $isStudent && !$id->isWrongId();

        $uniform = $checkUniform ? $this->uniform->current($student) : new UniformResult(UniformStatus::Unavailable);
        $exemptions = $checkUniform
            ? Exemption::with('type')->where('student_id', $personId)->whereDate('date', today())->get()
            : collect();

        $decision = $this->router->route(
            $id,
            $uniform,
            $this->presence->isInside($id->type, $personId),
            $exemptions
        );

        return [$decision, $uniform];
    }
}
