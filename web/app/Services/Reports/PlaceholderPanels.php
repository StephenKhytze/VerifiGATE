<?php

namespace App\Services\Reports;

use App\Enums\Gate\Direction;
use App\Enums\Gate\GateStatus;
use App\Enums\Gate\PersonType;
use App\Models\Event;
use App\Models\Exemption;
use App\Models\GateEvent;
use App\Models\Student;
use App\Support\SchoolClock;

/**
 * Feeds the Event Status and Uniform Exceptions dashboard cards from real database records.
 * Caller contracts and array shapes remain identical to the original placeholder class.
 */
final class PlaceholderPanels
{
    private const APPROVED = [
        GateStatus::Approved->value,
        GateStatus::ApprovedFlaggedUniform->value,
    ];

    /** @return array{active: bool, name: ?string, date: ?string, attendees: ?int, capacity: ?int} */
    public function eventStatus(): array
    {
        $now = SchoolClock::now();
        $event = Event::currentActive($now);

        if ($event === null) {
            return [
                'active' => false,
                'name' => null,
                'date' => null,
                'attendees' => null,
                'capacity' => null,
            ];
        }

        $studentAttendees = GateEvent::query()
            ->where('event_id', $event->id)
            ->where('direction', Direction::In->value)
            ->where('person_type', PersonType::Student->value)
            ->whereIn('status', self::APPROVED)
            ->distinct('student_id')
            ->count('student_id');

        $otherAttendees = GateEvent::query()
            ->where('event_id', $event->id)
            ->where('direction', Direction::In->value)
            ->where('person_type', '!=', PersonType::Student->value)
            ->whereIn('status', self::APPROVED)
            ->count();

        $capacity = $event->capacity ?? Student::query()->where('enrollment_status', 'active')->count();

        return [
            'active' => true,
            'name' => $event->name,
            'date' => $event->event_date?->format('F j, Y'),
            'attendees' => $studentAttendees + $otherAttendees,
            'capacity' => $capacity,
        ];
    }

    /** @return list<array{label: string, exceptions: list<array{name: string, info: bool}>}> */
    public function uniformExceptions(): array
    {
        $now = SchoolClock::now();
        $today = $now->toDateString();
        $rows = [];

        $todayEvents = Event::query()
            ->with('exemptionTypes')
            ->whereNull('cancelled_at')
            ->whereDate('event_date', $today)
            ->orderBy('start_time')
            ->orderBy('id')
            ->get();

        foreach ($todayEvents as $event) {
            if (! $event->requires_uniform_check) {
                $rows[] = [
                    'label' => $event->name,
                    'exceptions' => [['name' => 'Uniform check skipped', 'info' => true]],
                ];
                continue;
            }

            if ($event->exemptionTypes->isNotEmpty()) {
                $rows[] = [
                    'label' => $event->name,
                    'exceptions' => $event->exemptionTypes
                        ->map(fn ($type) => ['name' => $type->name, 'info' => true])
                        ->values()
                        ->all(),
                ];
            }
        }

        $studentExemptions = Exemption::query()
            ->with(['type', 'student.section.program'])
            ->whereDate('date', $today)
            ->get();

        $grouped = [];
        foreach ($studentExemptions as $exemption) {
            if (! $exemption->type) {
                continue;
            }
            $sec = $exemption->student?->section;
            $label = $sec?->program
                ? "{$sec->program->code} {$sec->year_or_grade}-{$sec->name}"
                : ($sec ? "Grade {$sec->year_or_grade} - {$sec->name}" : 'Individual Students');

            $grouped[$label][$exemption->type->name] = ['name' => $exemption->type->name, 'info' => false];
        }

        foreach ($grouped as $label => $items) {
            $rows[] = [
                'label' => $label,
                'exceptions' => array_values($items),
            ];
        }

        return $rows;
    }
}
