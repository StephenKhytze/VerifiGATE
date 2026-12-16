<?php

use App\Enums\Events\EventType;
use App\Enums\Gate\Direction;
use App\Enums\Gate\GateStatus;
use App\Enums\Gate\PersonType;
use App\Enums\Gate\VerificationMethod;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Event;
use App\Models\ExemptionType;
use App\Models\Faculty;
use App\Models\GateEvent;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\GateDemoSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    Storage::fake('public');
    $this->seed(GateDemoSeeder::class);
    $this->admin = User::factory()->admin()->create();
});

it('creates and updates an event with exemptions and private letter replacement', function () {
    $civilianId = ExemptionType::where('name', 'Civilian')->value('id');
    $deptShirtId = ExemptionType::where('name', 'Department Shirt')->value('id');
    $deptId = Department::firstOrFail()->id;

    $letter1 = UploadedFile::fake()->create('approval-v1.pdf', 200, 'application/pdf');

    $this->actingAs($this->admin)->post('/events', [
        'name' => 'Foundation Concert',
        'event_type' => 'major',
        'event_date' => '2026-12-20',
        'start_time' => '13:00',
        'end_time' => '19:00',
        'requires_ticket' => '1',
        'requires_uniform_check' => '0',
        'capacity' => 600,
        'exemption_type_ids' => [$civilianId],
        'letter' => $letter1,
    ])->assertRedirect();

    $event = Event::where('name', 'Foundation Concert')->firstOrFail();
    $firstPath = $event->letter_path;

    expect($firstPath)->not->toBeNull()
        ->and($event->letter_name)->toBe('approval-v1.pdf')
        ->and($event->requires_ticket)->toBeTrue()
        ->and($event->requires_uniform_check)->toBeFalse()
        ->and($event->exemptionTypes->pluck('id')->all())->toBe([$civilianId]);

    Storage::disk('local')->assertExists($firstPath);
    expect(Storage::disk('public')->allFiles())->toBe([]);

    // Serving letter through authenticated route works
    $this->actingAs($this->admin)->get("/events/{$event->id}/letter")
        ->assertOk();

    // Update to department event with new PNG letter deletes old private file
    $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    $letter2 = UploadedFile::fake()->createWithContent('approval-v2.png', $pngBytes);
    $this->actingAs($this->admin)->post("/events/{$event->id}", [
        '_method' => 'PUT',
        'name' => 'IT Dept Night',
        'event_type' => 'department',
        'department_id' => $deptId,
        'event_date' => '2026-12-21',
        'start_time' => '17:00',
        'end_time' => '21:00',
        'requires_ticket' => false,
        'requires_uniform_check' => true,
        'exemption_type_ids' => [$deptShirtId],
        'letter' => $letter2,
    ])->assertRedirect();

    $event->refresh();
    expect($event->name)->toBe('IT Dept Night')
        ->and($event->department_id)->toBe($deptId)
        ->and($event->letter_name)->toBe('approval-v2.png')
        ->and($event->exemptionTypes->pluck('id')->all())->toBe([$deptShirtId]);

    Storage::disk('local')->assertMissing($firstPath);
    Storage::disk('local')->assertExists($event->letter_path);
});

it('validates that end_time is later than start_time while allowing null open-ended times', function () {
    $this->actingAs($this->admin)->postJson('/events', [
        'name' => 'Overnight Invalid',
        'event_type' => 'major',
        'event_date' => '2026-12-20',
        'start_time' => '18:00',
        'end_time' => '07:00',
        'requires_ticket' => false,
        'requires_uniform_check' => false,
    ])->assertUnprocessable()->assertJsonValidationErrors(['end_time']);

    $this->actingAs($this->admin)->postJson('/events', [
        'name' => 'Same Time Invalid',
        'event_type' => 'major',
        'event_date' => '2026-12-20',
        'start_time' => '10:00',
        'end_time' => '10:00',
        'requires_ticket' => false,
        'requires_uniform_check' => false,
    ])->assertUnprocessable()->assertJsonValidationErrors(['end_time']);

    // Open-ended start or end null is allowed
    $this->actingAs($this->admin)->postJson('/events', [
        'name' => 'Open End Event',
        'event_type' => 'major',
        'event_date' => '2026-12-20',
        'start_time' => '09:00',
        'end_time' => null,
        'requires_ticket' => false,
        'requires_uniform_check' => false,
    ])->assertRedirect();

    $this->actingAs($this->admin)->postJson('/events', [
        'name' => 'All Day Event',
        'event_type' => 'department',
        'event_date' => '2026-12-21',
        'start_time' => null,
        'end_time' => null,
        'requires_ticket' => false,
        'requires_uniform_check' => true,
    ])->assertRedirect();
});

it('validates uploaded letter MIME types and size limits', function () {
    $badFile = UploadedFile::fake()->create('script.txt', 10, 'text/plain');
    $oversized = UploadedFile::fake()->create('huge.pdf', 6000, 'application/pdf');

    $this->actingAs($this->admin)->post('/events', [
        'name' => 'Bad Mime',
        'event_type' => 'major',
        'event_date' => '2026-12-20',
        'requires_ticket' => false,
        'requires_uniform_check' => false,
        'letter' => $badFile,
    ])->assertSessionHasErrors(['letter']);

    $this->actingAs($this->admin)->post('/events', [
        'name' => 'Oversized Letter',
        'event_type' => 'major',
        'event_date' => '2026-12-20',
        'requires_ticket' => false,
        'requires_uniform_check' => false,
        'letter' => $oversized,
    ])->assertSessionHasErrors(['letter']);
});

it('detects overlapping events and explains gate precedence', function () {
    $sy = SchoolYear::where('is_current', true)->firstOrFail();

    Event::create([
        'school_year_id' => $sy->id,
        'name' => 'Morning Department Fair',
        'event_type' => EventType::Department,
        'event_date' => '2026-12-20',
        'start_time' => '08:00:00',
        'end_time' => '14:00:00',
        'requires_ticket' => false,
    ]);

    $this->actingAs($this->admin)
        ->getJson('/events/overlaps?event_date=2026-12-20&start_time=12:00&end_time=16:00&name=Ticketed+Concert&requires_ticket=1&event_type=major')
        ->assertOk()
        ->assertJsonPath('has_overlap', true)
        ->assertJsonPath('overlapping.0.name', 'Morning Department Fair')
        ->assertJsonPath('priority_explanation', 'During overlapping hours, the gate will enforce "Ticketed Concert" (ticketed events take priority over unticketed events).');

    $this->actingAs($this->admin)
        ->getJson('/events/overlaps?event_date=2026-12-20&start_time=14:01&end_time=18:00&name=Late+Show&requires_ticket=0&event_type=major')
        ->assertOk()
        ->assertJsonPath('has_overlap', false);
});

it('prevents deleting events that have gate scans and allows cancel/archive instead', function () {
    $sy = SchoolYear::where('is_current', true)->firstOrFail();
    $student = Student::firstOrFail();

    $withoutScans = Event::create([
        'school_year_id' => $sy->id,
        'name' => 'Deletable Event',
        'event_type' => EventType::Department,
        'event_date' => '2026-12-25',
    ]);
    $this->actingAs($this->admin)->delete("/events/{$withoutScans->id}")->assertRedirect();
    expect(Event::find($withoutScans->id))->toBeNull();

    $withScans = Event::create([
        'school_year_id' => $sy->id,
        'name' => 'Scanned Event',
        'event_type' => EventType::Major,
        'event_date' => '2026-12-26',
    ]);
    GateEvent::create([
        'school_year_id' => $sy->id,
        'direction' => Direction::In,
        'person_type' => PersonType::Student,
        'student_id' => $student->id,
        'status' => GateStatus::Approved,
        'verification_method' => VerificationMethod::OcrAuto,
        'event_id' => $withScans->id,
        'scanned_at' => now(),
    ]);

    $this->actingAs($this->admin)->deleteJson("/events/{$withScans->id}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['event']);
    expect(Event::find($withScans->id))->not->toBeNull();

    $this->actingAs($this->admin)->post("/events/{$withScans->id}/cancel")->assertRedirect();
    $withScans->refresh();
    expect($withScans->cancelled_at)->not->toBeNull()
        ->and($withScans->isCurrentlyActive())->toBeFalse()
        ->and(Event::past()->pluck('id')->all())->toContain($withScans->id);
});

it('renders /events with archive department headcounts and serves the read-only event feed', function () {
    $sy = SchoolYear::where('is_current', true)->firstOrFail();
    $civilian = ExemptionType::where('name', 'Civilian')->firstOrFail();
    $collegeStudent = Student::whereHas('section', fn ($q) => $q->whereNotNull('program_id'))->firstOrFail();

    $past = Event::create([
        'school_year_id' => $sy->id,
        'name' => 'Past Event Archive Check',
        'event_type' => EventType::Major,
        'event_date' => '2020-01-15',
    ]);
    GateEvent::create([
        'school_year_id' => $sy->id,
        'direction' => Direction::In,
        'person_type' => PersonType::Student,
        'student_id' => $collegeStudent->id,
        'status' => GateStatus::Approved,
        'verification_method' => VerificationMethod::OcrAuto,
        'event_id' => $past->id,
        'scanned_at' => now()->subYears(2),
    ]);

    $upcoming = Event::create([
        'school_year_id' => $sy->id,
        'name' => 'Future Ribbon Event',
        'event_type' => EventType::Major,
        'event_date' => '2030-05-01',
        'requires_ticket' => true,
        'requires_uniform_check' => true,
    ]);
    $upcoming->exemptionTypes()->sync([$civilian->id]);

    $pageRes = $this->actingAs($this->admin)->get('/events')->assertOk();
    $archive = collect($pageRes->viewData('page')['props']['archive']);
    $archivedRow = $archive->firstWhere('id', $past->id);
    expect($archivedRow)->not->toBeNull()
        ->and($archivedRow['total_attendees'])->toBe(1)
        ->and($archivedRow['departments'][0]['department'])->toBe('DEMO Information Technology');

    $this->actingAs($this->admin)->getJson('/events/feed')
        ->assertOk()
        ->assertJsonFragment([
            'id' => $upcoming->id,
            'name' => 'Future Ribbon Event',
            'requires_ticket' => true,
            'requires_uniform_check' => true,
        ])
        ->assertJsonFragment([
            'id' => $civilian->id,
            'name' => 'Civilian',
        ]);
});

it('sums archive department headcounts cleanly across students, faculty, employees, and distinct visitors', function () {
    $sy = SchoolYear::where('is_current', true)->firstOrFail();
    $student = Student::firstOrFail();
    $faculty = Faculty::firstOrFail();
    $employee = Employee::firstOrFail();

    $past = Event::create([
        'school_year_id' => $sy->id,
        'name' => 'Mixed Participant Archive',
        'event_type' => EventType::Major,
        'event_date' => '2020-02-10',
    ]);

    foreach ([
        ['person_type' => PersonType::Student, 'student_id' => $student->id],
        ['person_type' => PersonType::Faculty, 'faculty_id' => $faculty->id],
        ['person_type' => PersonType::Employee, 'employee_id' => $employee->id],
        ['person_type' => PersonType::Visitor, 'visitor_name' => 'REPEAT GUEST'],
        ['person_type' => PersonType::Visitor, 'visitor_name' => 'REPEAT GUEST'],
    ] as $row) {
        GateEvent::create([
            'school_year_id' => $sy->id,
            'direction' => Direction::In,
            'status' => GateStatus::Approved,
            'verification_method' => VerificationMethod::OcrAuto,
            'event_id' => $past->id,
            'scanned_at' => now()->subYears(2),
            ...$row,
        ]);
    }

    $pageRes = $this->actingAs($this->admin)->get('/events')->assertOk();
    $row = collect($pageRes->viewData('page')['props']['archive'])->firstWhere('id', $past->id);

    expect($row)->not->toBeNull()
        ->and($row['total_attendees'])->toBe(4)
        ->and(array_sum(array_column($row['departments'], 'attendees')))->toBe(4);
});

it('reports the newer tied event as the gate winner even when editing that newer event', function () {
    $sy = SchoolYear::where('is_current', true)->firstOrFail();

    $older = Event::create([
        'school_year_id' => $sy->id,
        'name' => 'Older Tied Major',
        'event_type' => EventType::Major,
        'event_date' => '2026-12-23',
        'start_time' => '10:00:00',
        'end_time' => '15:00:00',
        'requires_ticket' => true,
    ]);
    $newer = Event::create([
        'school_year_id' => $sy->id,
        'name' => 'Newer Tied Major',
        'event_type' => EventType::Major,
        'event_date' => '2026-12-23',
        'start_time' => '11:00:00',
        'end_time' => '16:00:00',
        'requires_ticket' => true,
    ]);

    // Editing the newer tied event must state that Newer Tied Major wins, matching Event::currentActive().
    $this->actingAs($this->admin)
        ->getJson("/events/overlaps?event_date=2026-12-23&start_time=11:00&end_time=16:00&ignore_id={$newer->id}&name=Newer+Tied+Major&requires_ticket=1&event_type=major")
        ->assertOk()
        ->assertJsonPath('has_overlap', true)
        ->assertJsonPath('priority_explanation', 'During overlapping hours, the gate will enforce "Newer Tied Major" (when priority ties, the newer event record is selected by the gate).');

    // Editing the older tied event must also state that Newer Tied Major wins.
    $this->actingAs($this->admin)
        ->getJson("/events/overlaps?event_date=2026-12-23&start_time=10:00&end_time=15:00&ignore_id={$older->id}&name=Older+Tied+Major&requires_ticket=1&event_type=major")
        ->assertOk()
        ->assertJsonPath('has_overlap', true)
        ->assertJsonPath('priority_explanation', 'During overlapping hours, the gate will enforce "Newer Tied Major" (when priority ties, the newer event record is selected by the gate).');
});
