<?php

use App\Enums\Accounts\Permission;
use App\Enums\Events\EventType;
use App\Models\Department;
use App\Models\Event;
use App\Models\EventPayment;
use App\Models\ExemptionType;
use App\Models\GateEvent;
use App\Models\Program;
use App\Models\SchoolYear;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\EventsDemoSeeder;
use Database\Seeders\GateDemoSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function seedBaseStudentForEventTests(): array
{
    return Model::unguarded(function () {
        $sy = SchoolYear::create([
            'label' => '2026-2027',
            'starts_on' => '2026-06-01',
            'ends_on' => '2027-03-31',
            'is_current' => true,
        ]);
        $dept = Department::create(['name' => 'Test IT Department']);
        $prog = Program::create(['department_id' => $dept->id, 'code' => 'BSIT']);
        $sec = Section::create([
            'school_year_id' => $sy->id,
            'level' => 'college',
            'program_id' => $prog->id,
            'year_or_grade' => 1,
            'name' => '1A',
        ]);
        $student = Student::create([
            'student_number' => 'C26-0001',
            'last_name' => 'TEST',
            'first_name' => 'ALICE',
            'section_id' => $sec->id,
        ]);

        return [$sy, $dept, $student];
    });
}

it('creates event tables with safe defaults and nullable gate_events.event_id', function () {
    expect(Schema::hasTable('events'))->toBeTrue()
        ->and(Schema::hasTable('event_exemption_types'))->toBeTrue()
        ->and(Schema::hasTable('event_payments'))->toBeTrue()
        ->and(Schema::hasColumn('gate_events', 'event_id'))->toBeTrue();

    [$sy, , $student] = seedBaseStudentForEventTests();

    $event = Event::create([
        'school_year_id' => $sy->id,
        'name' => 'Foundation Concert',
        'event_type' => EventType::Major,
        'event_date' => '2026-12-12',
        'requires_ticket' => true,
    ]);

    // Missing payment row treats student as unpaid.
    expect($event->isPaidFor($student))->toBeFalse();

    // Inserting without specifying is_paid defaults to false at both DB & model level.
    DB::table('event_payments')->insert([
        'event_id' => $event->id,
        'student_id' => $student->id,
    ]);
    $payment = EventPayment::where('event_id', $event->id)->where('student_id', $student->id)->firstOrFail();

    expect($payment->is_paid)->toBeFalse()
        ->and($event->isPaidFor($student))->toBeFalse();

    $payment->update(['is_paid' => true]);
    expect($event->isPaidFor($student))->toBeTrue();

    // Non-ticketed events always pass payment check.
    $freeEvent = Event::create([
        'school_year_id' => $sy->id,
        'name' => 'Free Assembly',
        'event_type' => EventType::Department,
        'event_date' => '2026-12-13',
        'requires_ticket' => false,
    ]);
    expect($freeEvent->isPaidFor($student))->toBeTrue();
});

it('evaluates whole-day and time-windowed event boundaries in Asia/Manila', function () {
    [$sy] = seedBaseStudentForEventTests();

    $wholeDay = Event::create([
        'school_year_id' => $sy->id,
        'name' => 'All-Day Event',
        'event_type' => EventType::Major,
        'event_date' => '2026-12-12',
        'start_time' => null,
        'end_time' => null,
    ]);

    $bounded = Event::create([
        'school_year_id' => $sy->id,
        'name' => 'Morning Ceremony',
        'event_type' => EventType::Department,
        'event_date' => '2026-12-12',
        'start_time' => '08:00',
        'end_time' => '17:00',
    ]);

    // 2026-12-11 23:59:59 Manila == 2026-12-11 15:59:59 UTC (before event date)
    $beforeDay = CarbonImmutable::parse('2026-12-11 23:59:59', 'Asia/Manila')->utc();
    // 2026-12-12 00:00:00 Manila == 2026-12-11 16:00:00 UTC (UTC date is still Dec 11!)
    $manilaMidnightStart = CarbonImmutable::parse('2026-12-12 00:00:00', 'Asia/Manila')->utc();
    $beforeWindow = CarbonImmutable::parse('2026-12-12 07:59:59', 'Asia/Manila')->utc();
    $exactStart = CarbonImmutable::parse('2026-12-12 08:00:00', 'Asia/Manila')->utc();
    $exactEnd = CarbonImmutable::parse('2026-12-12 17:00:00', 'Asia/Manila')->utc();
    $afterWindow = CarbonImmutable::parse('2026-12-12 17:00:01', 'Asia/Manila')->utc();
    // 2026-12-13 00:00:00 Manila == 2026-12-12 16:00:00 UTC (UTC date is still Dec 12!)
    $manilaMidnightEnd = CarbonImmutable::parse('2026-12-13 00:00:00', 'Asia/Manila')->utc();

    expect(Event::active($beforeDay)->pluck('id')->all())->toBe([])
        ->and(Event::active($manilaMidnightStart)->pluck('id')->all())->toBe([$wholeDay->id])
        ->and(Event::active($beforeWindow)->pluck('id')->all())->toBe([$wholeDay->id])
        ->and(Event::active($exactStart)->pluck('id')->all())->toEqualCanonicalizing([$wholeDay->id, $bounded->id])
        ->and(Event::active($exactEnd)->pluck('id')->all())->toEqualCanonicalizing([$wholeDay->id, $bounded->id])
        ->and(Event::active($afterWindow)->pluck('id')->all())->toBe([$wholeDay->id])
        ->and(Event::active($manilaMidnightEnd)->pluck('id')->all())->toBe([])
        ->and($bounded->isCurrentlyActive($exactStart))->toBeTrue()
        ->and($bounded->isCurrentlyActive($afterWindow))->toBeFalse();
});

it('prioritizes overlapping active events and detects overlaps accurately', function () {
    [$sy, $dept] = seedBaseStudentForEventTests();

    $deptUnticketed = Event::create([
        'school_year_id' => $sy->id,
        'name' => 'Department Assembly',
        'event_type' => EventType::Department,
        'department_id' => $dept->id,
        'event_date' => '2026-12-12',
        'start_time' => '08:00:00',
        'end_time' => '17:00:00',
        'requires_ticket' => false,
    ]);

    $majorTicketed = Event::create([
        'school_year_id' => $sy->id,
        'name' => 'Battle of the Bands',
        'event_type' => EventType::Major,
        'event_date' => '2026-12-12',
        'start_time' => '13:00:00',
        'end_time' => '18:00:00',
        'requires_ticket' => true,
    ]);

    $morningAt10 = CarbonImmutable::parse('2026-12-12 10:00:00', 'Asia/Manila');
    $overlapAt14 = CarbonImmutable::parse('2026-12-12 14:00:00', 'Asia/Manila');

    expect(Event::currentActive($morningAt10)?->id)->toBe($deptUnticketed->id)
        ->and(Event::currentActive($overlapAt14)?->id)->toBe($majorTicketed->id)
        ->and(Event::overlapping('2026-12-12', '12:00', '14:00')->count())->toBe(2)
        ->and(Event::overlapping('2026-12-12', '17:01', '18:00', $majorTicketed->id)->count())->toBe(0);
});

it('separates upcoming and past events correctly in Manila time', function () {
    [$sy] = seedBaseStudentForEventTests();
    $now = CarbonImmutable::parse('2026-12-12 14:00:00', 'Asia/Manila');

    $endedToday = Event::create([
        'school_year_id' => $sy->id,
        'name' => 'Morning Event',
        'event_type' => EventType::Department,
        'event_date' => '2026-12-12',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
    ]);
    $stillRunningToday = Event::create([
        'school_year_id' => $sy->id,
        'name' => 'Afternoon Event',
        'event_type' => EventType::Major,
        'event_date' => '2026-12-12',
        'start_time' => '13:00:00',
        'end_time' => '17:00:00',
    ]);
    $future = Event::create([
        'school_year_id' => $sy->id,
        'name' => 'Tomorrow Event',
        'event_type' => EventType::Major,
        'event_date' => '2026-12-13',
    ]);

    expect(Event::past($now)->pluck('id')->all())->toBe([$endedToday->id])
        ->and(Event::upcoming($now)->pluck('id')->all())->toBe([$stillRunningToday->id, $future->id]);
});

it('grants events.mark_payment only to admin by default and allows user override', function () {
    $admin = User::factory()->admin()->create();
    $faculty = User::factory()->faculty()->create();
    $guard = User::factory()->guard()->create();

    expect($admin->hasPermission(Permission::MarkEventPayment))->toBeTrue()
        ->and($faculty->hasPermission(Permission::MarkEventPayment))->toBeFalse()
        ->and($guard->hasPermission(Permission::MarkEventPayment))->toBeFalse();

    DB::table('user_permissions')->insert([
        'user_id' => $faculty->id,
        'permission' => Permission::MarkEventPayment->value,
        'allowed' => true,
    ]);

    expect($faculty->fresh()->hasPermission(Permission::MarkEventPayment))->toBeTrue();
});

it('seeds demo events idempotently with paired exits and no attendance_status distortion', function () {
    $this->seed(GateDemoSeeder::class);
    $this->seed(EventsDemoSeeder::class);
    $this->seed(EventsDemoSeeder::class);

    $events = Event::all();
    $eventGateRows = GateEvent::whereNotNull('event_id')->get();

    expect($events->count())->toBe(4)
        ->and($eventGateRows->isNotEmpty())->toBeTrue()
        ->and($eventGateRows->every(fn (GateEvent $g) => $g->attendance_status === null))->toBeTrue()
        ->and(GateEvent::whereNotNull('event_id')->whereNotNull('paired_entry_id')->exists())->toBeTrue()
        ->and(EventPayment::where('is_paid', false)->exists())->toBeTrue()
        ->and(EventPayment::where('is_paid', true)->exists())->toBeTrue()
        ->and(ExemptionType::count())->toBeGreaterThanOrEqual(3);
});
