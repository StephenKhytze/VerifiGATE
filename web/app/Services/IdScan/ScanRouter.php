<?php

namespace App\Services\IdScan;

use App\Enums\Gate\FlagReason;
use App\Enums\Gate\GateStatus;
use App\Enums\Gate\PersonType;
use App\Enums\Gate\UniformStatus;
use App\Models\Exemption;
use Illuminate\Support\Collection;

/** Pure decision logic: no database writes, easy to test. */
final class ScanRouter
{
    /** @param Collection<int, Exemption> $exemptions today's exemptions for this student */
    public function route(
        Identity $id,
        UniformResult $uniform,
        bool $inside,
        Collection $exemptions,
        ?EventContext $event = null,
    ): Decision {
        $t = config('verifigate.thresholds');
        $flags = $id->flags;

        if ($id->type === PersonType::Unknown) {
            return new Decision(GateStatus::Pending, $flags);
        }
        if ($id->type === PersonType::Visitor) {
            $flags[] = FlagReason::VisitorReview;
            return new Decision(GateStatus::Pending, $this->unique($flags));
        }

        if (($id->ocrConfidence ?? 0) < $t['ocr_high']) {
            $flags[] = FlagReason::LowOcrConfidence;
        }
        if (($id->nameScore ?? 0) < $t['name_min']) {
            $flags[] = FlagReason::NameMismatch;
        }
        if ($inside) {
            $flags[] = FlagReason::AlreadyInside;
        }

        $exemptionId = null;
        if ($id->type === PersonType::Student) {
            if ($event !== null && $event->requiresTicket && ! $event->isPaid) {
                $flags[] = FlagReason::EventUnpaid;
            }

            if ($event === null || $event->requiresUniformCheck) {
                switch ($uniform->status) {
                    case UniformStatus::Compliant:
                        break;
                    case UniformStatus::NonCompliant:
                        $explained = $this->explaining($exemptions, $uniform->detectedLabel);
                        if ($explained) {
                            $exemptionId = $explained->id;
                        } elseif ($event !== null && $this->eventExplains($event->allowedExemptionNames, $uniform->detectedLabel)) {
                            // Event-wide exemptions allow entry without fabricating per-student exemption rows.
                        } else {
                            $flags[] = FlagReason::UniformNonCompliant;
                        }
                        break;
                    case UniformStatus::LowConfidence:
                        $flags[] = FlagReason::UniformLowConfidence;
                        break;
                    case UniformStatus::Unavailable:
                        $flags[] = FlagReason::UniformUnavailable;
                        break;
                }
            }
        }

        $flags = $this->unique($flags);

        return new Decision($flags ? GateStatus::Pending : GateStatus::Approved, $flags, $exemptionId);
    }

    /** @param list<FlagReason> $flags @return list<FlagReason> */
    private function unique(array $flags): array
    {
        return collect($flags)->unique(fn (FlagReason $f) => $f->value)->values()->all();
    }

    private function explaining(Collection $exemptions, ?string $label): ?Exemption
    {
        $label = $label ? Names::norm($label) : null;

        return $exemptions->first(function (Exemption $e) use ($label) {
            return $this->matchesExemptionName($e->type->name, $label);
        });
    }

    /** @param list<string> $allowedNames */
    private function eventExplains(array $allowedNames, ?string $label): bool
    {
        $label = $label ? Names::norm($label) : null;

        foreach ($allowedNames as $exemptionName) {
            if ($this->matchesExemptionName($exemptionName, $label)) {
                return true;
            }
        }

        return false;
    }

    private function matchesExemptionName(string $exemptionName, ?string $normalizedLabel): bool
    {
        $name = Names::norm($exemptionName);

        return in_array($name, config('verifigate.any_clothes_exemptions'), true)
            || ($normalizedLabel !== null && $name === $normalizedLabel);
    }
}
