<?php

use App\Models\Guardian;
use App\Models\PickupAuthorization;
use App\Models\SchoolYear;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\GateDemoSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'verifigate.station_token' => 't',
        'verifigate.ocr.url' => 'http://127.0.0.1:8001',
        'verifigate.ocr.token' => 'x',
        'verifigate.uniform_mode' => 'stub_compliant',
        'verifigate.visitors.name_cache_store' => 'array',
    ]);
    $this->seed(GateDemoSeeder::class);
});

function visitorPathLine(string $text, float $confidence = 0.97, int $y = 0): array
{
    return [
        'text' => $text,
        'confidence' => $confidence,
        'box' => [[0, $y], [90, $y], [90, $y + 9], [0, $y + 9]],
    ];
}

function visitorPathNationalId(string $last, string $given): array
{
    return [
        visitorPathLine('LAST NAME', 0.97, 0),
        visitorPathLine($last, 0.97, 20),
        visitorPathLine('GIVEN NAMES', 0.97, 40),
        visitorPathLine($given, 0.97, 60),
    ];
}

function visitorPathFakeOcr(array $lines, string $hint = 'national_id'): void
{
    Http::fake(['*/ocr' => Http::response([
        'lines' => $lines,
        'mean_confidence' => 0.97,
        'type_hint' => $hint,
    ])]);
}

function visitorPathScan($test, int $attempt = 1)
{
    return $test->call('POST', "/api/station/scans?attempt={$attempt}", [], [], [],
        ['HTTP_X_STATION_TOKEN' => 't', 'CONTENT_TYPE' => 'image/jpeg'], 'jpeg-bytes');
}

function visitorPathGuardian(string $first, string $last): Guardian
{
    return Model::unguarded(fn () => Guardian::create([
        'last_name' => $last,
        'first_name' => $first,
        'mobile_number' => '09000000003',   // FAKE
    ]));
}

function visitorPathAuthorize(Guardian $guardian, Student $student): void
{
    Model::unguarded(fn () => PickupAuthorization::create([
        'guardian_id' => $guardian->id,
        'student_id' => $student->id,
        'relationship' => 'Relative',
    ]));
}

function visitorPathElemStudent(string $number): Student
{
    $section = Model::unguarded(fn () => Section::create([
        'school_year_id' => SchoolYear::where('is_current', true)->value('id'),
        'level' => 'elem',
        'year_or_grade' => 3,
        'name' => 'Test elem',
    ]));

    return Model::unguarded(fn () => Student::create([
        'student_number' => $number,
        'last_name' => 'ELEMTEST',
        'first_name' => 'PAT',
        'middle_name' => 'X',
        'suffix' => null,
        'sex' => 'male',
        'section_id' => $section->id,
    ]));
}

it('sends an authorized guardian to the guard with the student they may collect', function () {
    visitorPathFakeOcr(visitorPathNationalId('DE GUZMAN', 'ELENA'));

    $id = visitorPathScan($this)->assertOk()->assertJsonPath('result', 'pending')->json('event_id');

    $this->assertDatabaseHas('gate_event_flags', ['gate_event_id' => $id, 'reason' => 'visitor_review']);
    $this->assertDatabaseMissing('gate_event_flags', ['gate_event_id' => $id, 'reason' => 'visitor_no_pickup_authorization']);

    $student = Student::where('student_number', 'H24-0137')->firstOrFail();
    $this->actingAs(User::factory()->create());
    $this->getJson('/gate/state')->assertOk()
        ->assertJsonPath('mode', 'review')
        ->assertJsonPath('current.pickup', [$student->displayName()]);
});

it('treats an elementary student as eligible', function () {
    $guardian = visitorPathGuardian('MARITES', 'ELEMPARENT');
    $student = visitorPathElemStudent('E24-9301');
    visitorPathAuthorize($guardian, $student);
    visitorPathFakeOcr(visitorPathNationalId('ELEMPARENT', 'MARITES'));

    $id = visitorPathScan($this)->assertOk()->json('event_id');

    $this->assertDatabaseMissing('gate_event_flags', ['gate_event_id' => $id, 'reason' => 'visitor_no_pickup_authorization']);
    $this->actingAs(User::factory()->create());
    $this->getJson('/gate/state')->assertJsonPath('current.pickup', [$student->displayName()]);
});

it('flags a guardian who is only registered for a senior-high student', function () {
    $guardian = visitorPathGuardian('LORNA', 'TANTOCO');
    visitorPathAuthorize($guardian, Student::where('student_number', 'H24-9004')->firstOrFail());
    visitorPathFakeOcr(visitorPathNationalId('TANTOCO', 'LORNA'));

    $id = visitorPathScan($this)->assertOk()->assertJsonPath('result', 'pending')->json('event_id');

    $this->assertDatabaseHas('gate_events', ['id' => $id, 'guardian_id' => $guardian->id]);
    $this->assertDatabaseHas('gate_event_flags', ['gate_event_id' => $id, 'reason' => 'visitor_no_pickup_authorization']);
    $this->actingAs(User::factory()->create());
    $this->getJson('/gate/state')->assertJsonPath('current.pickup', []);
});

it('flags an unknown visitor with no pickup authorization', function () {
    visitorPathFakeOcr(visitorPathNationalId('SANTOS', 'PEDRO'));

    $id = visitorPathScan($this)->assertOk()->assertJsonPath('result', 'pending')->json('event_id');

    $this->assertDatabaseHas('gate_events', ['id' => $id, 'person_type' => 'visitor', 'guardian_id' => null]);
    $this->assertDatabaseHas('gate_event_flags', ['gate_event_id' => $id, 'reason' => 'visitor_review']);
    $this->assertDatabaseHas('gate_event_flags', ['gate_event_id' => $id, 'reason' => 'visitor_no_pickup_authorization']);
});

it('flags another kind of readable ID with no pickup authorization', function () {
    visitorPathFakeOcr([
        visitorPathLine('REPUBLIC OF NOWHERE', 0.9),
        visitorPathLine('DRIVER LICENSE', 0.9),
        visitorPathLine('SANTOS PEDRO', 0.9),
        visitorPathLine('SAMPLE ID', 0.9),
    ], 'unknown');

    $id = visitorPathScan($this)->assertOk()->assertJsonPath('result', 'pending')->json('event_id');

    $this->assertDatabaseHas('gate_events', ['id' => $id, 'person_type' => 'visitor', 'id_type' => 'Other ID']);
    $this->assertDatabaseHas('gate_event_flags', ['gate_event_id' => $id, 'reason' => 'visitor_no_pickup_authorization']);
});

it('does not guess between two guardians with the same name', function () {
    $student = visitorPathElemStudent('E24-9302');
    foreach (range(1, 2) as $n) {
        visitorPathAuthorize(visitorPathGuardian('ROSA', 'TWINNAME'), $student);
    }
    visitorPathFakeOcr(visitorPathNationalId('TWINNAME', 'ROSA'));

    $id = visitorPathScan($this)->assertOk()->json('event_id');

    $this->assertDatabaseHas('gate_events', ['id' => $id, 'guardian_id' => null]);
    $this->assertDatabaseHas('gate_event_flags', ['gate_event_id' => $id, 'reason' => 'ambiguous_match']);
    $this->assertDatabaseHas('gate_event_flags', ['gate_event_id' => $id, 'reason' => 'visitor_no_pickup_authorization']);
});

it('keeps an unregistered visitor name out of the database', function () {
    visitorPathFakeOcr(visitorPathNationalId('SANTOS', 'PEDRO'));

    $id = visitorPathScan($this)->assertOk()->json('event_id');

    $this->assertDatabaseHas('gate_events', ['id' => $id, 'visitor_name' => null]);
    $this->actingAs(User::factory()->create());
    $this->getJson('/gate/state')->assertJsonPath('current.name', 'SANTOS, PEDRO');
});

it('forgets the visitor name after it expires', function () {
    visitorPathFakeOcr(visitorPathNationalId('SANTOS', 'PEDRO'));
    visitorPathScan($this)->assertOk();
    $this->actingAs(User::factory()->create());

    $this->travel(11)->minutes();

    $this->getJson('/gate/state')->assertJsonPath('recent.0.name', 'Visitor');
});

it('creates only one event when the same wrong ID is scanned again', function () {
    visitorPathFakeOcr([
        visitorPathLine('JUAN MIGUEL C. DE GUZMAN'),
        visitorPathLine('Student No.: H24-0137', 0.96),
    ], 'lc_card');

    visitorPathScan($this, 2)->assertOk()->assertJsonPath('result', 'flagged');
    visitorPathScan($this, 2)->assertOk()->assertJsonPath('result', 'duplicate');

    $this->assertDatabaseCount('gate_events', 1);
});

it('lets a student scan again after the guard denied the entry', function () {
    config(['verifigate.uniform_mode' => 'unavailable']);
    visitorPathFakeOcr([
        visitorPathLine('LAGUNA COLLEGE', 0.99),
        visitorPathLine('JUAN MIGUEL C. DE GUZMAN'),
        visitorPathLine('Student No.: H24-0137', 0.96),
    ], 'lc_card');

    $id = visitorPathScan($this)->assertOk()->assertJsonPath('result', 'pending')->json('event_id');
    $this->actingAs(User::factory()->create());
    $this->postJson("/gate/events/{$id}/decision", ['decision' => 'deny'])->assertOk();

    visitorPathScan($this)->assertOk()->assertJsonPath('result', 'pending');

    $this->assertDatabaseCount('gate_events', 2);
});

it('keeps the no-pickup flag in the log when the guard approves the visitor', function () {
    visitorPathFakeOcr(visitorPathNationalId('SANTOS', 'PEDRO'));
    $id = visitorPathScan($this)->assertOk()->json('event_id');
    $this->actingAs(User::factory()->create());

    $this->postJson("/gate/events/{$id}/decision", ['decision' => 'approve'])
        ->assertOk()->assertJsonPath('status', 'approved');

    $this->assertDatabaseHas('gate_event_flags', ['gate_event_id' => $id, 'reason' => 'visitor_no_pickup_authorization']);
});
