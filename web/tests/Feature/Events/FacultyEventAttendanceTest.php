<?php

use App\Enums\Events\EventType;
use App\Enums\Gate\Direction;
use App\Enums\Gate\GateStatus;
use App\Enums\Gate\PersonType;
use App\Enums\Gate\UniformStatus;
use App\Enums\Gate\VerificationMethod;
use App\Models\Event;
use App\Models\EventPayment;
use App\Models\GateEvent;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\GateDemoSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->withoutVite();
    config([
        'app.timezone' => 'UTC',
        'verifigate.reports.timezone' => 'Asia/Manila',
        'verifigate.reports.mock.faculty' => ['program' => 'BSIT', 'year' => 1],
    ]);
    $this->seed(GateDemoSeeder::class);
    $this->faculty = User::factory()->faculty()->create();
});

afterEach(function () {
    CarbonImmutable::setTestNow();
});

it('requires events.view permission for /events/attendance and CSV export', function () {
    $this->get('/events/attendance')->assertRedirect();

    $this->actingAs($this->faculty)->get('/events/attendance')->assertOk();

    DB::table('user_permissions')->insert([
        'user_id' => $this->faculty->id,
        'permission' => 'events.view',
        'allowed' => false,
    ]);

    $this->actingAs($this->faculty)->get('/events/attendance')->assertForbidden();
    $this->actingAs($this->faculty)->get('/events/attendance/export')->assertForbidden();
});

it('shows ALL ongoing event participants across departments without FacultyStudentScope and hides payment/uniform/guardian data', function () {
    $nowManila = CarbonImmutable::parse('2026-12-14 14:00:00', 'Asia/Manila');
    CarbonImmutable::setTestNow($nowManila->utc());

    $sy = SchoolYear::where('is_current', true)->firstOrFail();
    $collegeStudent = Student::where('student_number', 'C24-9001')->firstOrFail(); // BSIT Year 1
    $jhsStudent = Student::where('student_number', 'H24-0137')->firstOrFail();     // JHS Grade 10 (outside mock faculty scope; has guardian in GateDemoSeeder)

    $event = Event::create([
        'school_year_id' => $sy->id,
        'name' => 'All-Campus Summit',
        'event_type' => EventType::Major,
        'event_date' => '2026-12-14',
        'start_time' => '09:00:00',
        'end_time' => '18:00:00',
        'requires_ticket' => true,
        'requires_uniform_check' => true,
    ]);
    EventPayment::create(['event_id' => $event->id, 'student_id' => $collegeStudent->id, 'is_paid' => true]);

    $entry1 = GateEvent::create([
        'school_year_id' => $sy->id,
        'direction' => Direction::In,
        'person_type' => PersonType::Student,
        'student_id' => $collegeStudent->id,
        'status' => GateStatus::Approved,
        'uniform_status' => UniformStatus::Compliant,
        'uniform_confidence' => 98.5,
        'verification_method' => VerificationMethod::OcrAuto,
        'event_id' => $event->id,
        'scanned_at' => $nowManila->subHours(2)->utc(),
    ]);
    GateEvent::create([
        'school_year_id' => $sy->id,
        'direction' => Direction::Out,
        'person_type' => PersonType::Student,
        'student_id' => $collegeStudent->id,
        'status' => GateStatus::Approved,
        'verification_method' => VerificationMethod::OcrAuto,
        'event_id' => $event->id,
        'paired_entry_id' => $entry1->id,
        'scanned_at' => $nowManila->subMinutes(30)->utc(),
    ]);
    GateEvent::create([
        'school_year_id' => $sy->id,
        'direction' => Direction::In,
        'person_type' => PersonType::Student,
        'student_id' => $jhsStudent->id,
        'status' => GateStatus::ApprovedFlaggedUniform,
        'uniform_status' => UniformStatus::NonCompliant,
        'uniform_confidence' => 91.0,
        'verification_method' => VerificationMethod::OcrAuto,
        'event_id' => $event->id,
        'scanned_at' => $nowManila->subHour()->utc(),
    ]);

    $res = $this->actingAs($this->faculty)
        ->get('/events/attendance?sort_by=student_number&sort_dir=desc')
        ->assertOk();

    $props = $res->viewData('page')['props'];
    expect($props['mode'])->toBe('ongoing')
        ->and($props['ongoingEvent']['name'])->toBe('All-Campus Summit')
        ->and($props['attendees'])->toHaveCount(2);

    // Verify sorting (H24-0137 > C24-9001 descending) and exit time handling
    expect($props['attendees'][0]['student_number'])->toBe('H24-0137')
        ->and($props['attendees'][0]['exit_time'])->toBeNull()
        ->and($props['attendees'][1]['student_number'])->toBe('C24-9001')
        ->and($props['attendees'][1]['exit_time'])->not->toBeNull();

    // Ensure NO payment, uniform, or guardian fields leak to faculty props
    foreach ($props['attendees'] as $row) {
        expect(array_keys($row))->toEqualCanonicalizing([
            'id',
            'name',
            'student_number',
            'department',
            'entry_time',
            'entry_sort',
            'exit_time',
            'exit_sort',
        ]);
    }
    $encoded = json_encode($props);
    expect($encoded)->not->toContain('is_paid')
        ->and($encoded)->not->toContain('uniform_status')
        ->and($encoded)->not->toContain('ELENA'); // guardian DE GUZMAN, ELENA from GateDemoSeeder

    // Search filter + CSV export
    $filteredRes = $this->actingAs($this->faculty)
        ->get('/events/attendance?search=H24-0137')
        ->assertOk();
    expect($filteredRes->viewData('page')['props']['attendees'])->toHaveCount(1);

    $csvRes = $this->actingAs($this->faculty)
        ->get('/events/attendance/export?search=H24-0137')
        ->assertOk();
    expect($csvRes->headers->get('content-type'))->toContain('text/csv');
    $csvContent = $csvRes->streamedContent();
    expect($csvContent)->toContain('H24-0137')
        ->and($csvContent)->not->toContain('C24-9001');
});

it('excludes cancelled events from ongoing view and lists archived & cancelled events with departments when idle', function () {
    $nowManila = CarbonImmutable::parse('2026-12-14 14:00:00', 'Asia/Manila');
    CarbonImmutable::setTestNow($nowManila->utc());

    $sy = SchoolYear::where('is_current', true)->firstOrFail();
    $student = Student::where('student_number', 'C24-9001')->firstOrFail();

    $cancelledToday = Event::create([
        'school_year_id' => $sy->id,
        'name' => 'Cancelled Today Event',
        'event_type' => EventType::Major,
        'event_date' => '2026-12-14',
        'cancelled_at' => $nowManila->subHour()->utc(),
    ]);
    $pastEvent = Event::create([
        'school_year_id' => $sy->id,
        'name' => 'Archived Past Event',
        'event_type' => EventType::Department,
        'event_date' => '2026-12-01',
    ]);
    GateEvent::create([
        'school_year_id' => $sy->id,
        'direction' => Direction::In,
        'person_type' => PersonType::Student,
        'student_id' => $student->id,
        'status' => GateStatus::Approved,
        'verification_method' => VerificationMethod::OcrAuto,
        'event_id' => $pastEvent->id,
        'scanned_at' => CarbonImmutable::parse('2026-12-01 10:00:00', 'Asia/Manila')->utc(),
    ]);

    $res = $this->actingAs($this->faculty)->get('/events/attendance')->assertOk();
    $props = $res->viewData('page')['props'];

    expect($props['mode'])->toBe('archive')
        ->and($props['ongoingEvent'])->toBeNull();

    $archive = collect($props['archive']);
    $cancelledRow = $archive->firstWhere('id', $cancelledToday->id);
    $pastRow = $archive->firstWhere('id', $pastEvent->id);

    expect($cancelledRow)->not->toBeNull()
        ->and($cancelledRow['is_cancelled'])->toBeTrue()
        ->and($pastRow)->not->toBeNull()
        ->and($pastRow['total_attendees'])->toBe(1)
        ->and($pastRow['departments'][0]['department'])->toContain('Information Technology')
        ->and($pastRow['attendees'][0]['student_number'])->toBe('C24-9001');

    // Archived event CSV export works
    $csv = $this->actingAs($this->faculty)
        ->get("/events/attendance/export?event_id={$pastEvent->id}")
        ->assertOk()
        ->streamedContent();
    expect($csv)->toContain('C24-9001');
});
