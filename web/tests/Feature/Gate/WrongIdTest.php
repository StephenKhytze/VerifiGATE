<?php

use App\Models\Guardian;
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
    ]);
    $this->seed(GateDemoSeeder::class);
});

function wrongIdLine(string $text, float $confidence = 0.97, int $y = 0): array
{
    return [
        'text' => $text,
        'confidence' => $confidence,
        'box' => [[0, $y], [90, $y], [90, $y + 9], [0, $y + 9]],
    ];
}

function wrongIdNationalId(string $last, string $given): array
{
    return [
        wrongIdLine('LAST NAME', 0.97, 0),
        wrongIdLine($last, 0.97, 20),
        wrongIdLine('GIVEN NAMES', 0.97, 40),
        wrongIdLine($given, 0.97, 60),
    ];
}

function wrongIdStudentCard(bool $withSchoolText): array
{
    $lines = [
        wrongIdLine('JUAN MIGUEL C. DE GUZMAN'),
        wrongIdLine('Student No.: H24-0137', 0.96),
    ];

    return $withSchoolText ? [wrongIdLine('LAGUNA COLLEGE', 0.99), ...$lines] : $lines;
}

function wrongIdFakeOcr(array $lines, string $hint): void
{
    Http::fake(['*/ocr' => Http::response([
        'lines' => $lines,
        'mean_confidence' => 0.97,
        'type_hint' => $hint,
    ])]);
}

function wrongIdScan($test, int $attempt = 2)
{
    return $test->call('POST', "/api/station/scans?attempt={$attempt}", [], [], [],
        ['HTTP_X_STATION_TOKEN' => 't', 'CONTENT_TYPE' => 'image/jpeg'], 'jpeg-bytes');
}

it('flags a student number on a card without the school text', function () {
    wrongIdFakeOcr(wrongIdStudentCard(false), 'lc_card');

    wrongIdScan($this)->assertOk()->assertJsonPath('result', 'flagged');

    $this->assertDatabaseHas('gate_events', [
        'person_type' => 'student',
        'student_id' => Student::where('student_number', 'H24-0137')->value('id'),
        'status' => 'flagged',
        'decided_by' => 'system',
        'scan_attempts' => 2,
        'uniform_status' => null,
    ]);
    $this->assertDatabaseHas('gate_event_flags', ['reason' => 'non_school_id']);
    $this->assertDatabaseMissing('gate_events', ['status' => 'approved']);
});

it('reads a card without the school text once more before flagging it', function () {
    wrongIdFakeOcr(wrongIdStudentCard(false), 'lc_card');

    wrongIdScan($this, 1)->assertOk()->assertJsonPath('result', 'retry');

    $this->assertDatabaseCount('gate_events', 0);
});

it('still approves a card that carries the school text', function () {
    wrongIdFakeOcr(wrongIdStudentCard(true), 'lc_card');

    wrongIdScan($this, 1)->assertOk()->assertJsonPath('result', 'approved');
});

it('flags a faculty or employee number on a card without the school text', function (string $number, string $name, string $type) {
    wrongIdFakeOcr([wrongIdLine($name), wrongIdLine($number)], 'unknown');

    wrongIdScan($this)->assertOk()->assertJsonPath('result', 'flagged');

    $this->assertDatabaseHas('gate_events', ['person_type' => $type, 'status' => 'flagged']);
})->with([
    'faculty' => ['FAC-9001', 'CARLA M. REYES', 'faculty'],
    'employee' => ['EMP-9001', 'RICARDO S. BAUTISTA', 'employee'],
]);

it('flags a National ID that carries a student name', function () {
    wrongIdFakeOcr(wrongIdNationalId('DE GUZMAN', 'JUAN MIGUEL'), 'national_id');

    wrongIdScan($this, 1)->assertOk()->assertJsonPath('result', 'flagged');

    $this->assertDatabaseHas('gate_events', [
        'person_type' => 'student',
        'student_id' => Student::where('student_number', 'H24-0137')->value('id'),
        'id_type' => 'National ID',
        'status' => 'flagged',
        'decided_by' => 'system',
    ]);
    $this->assertDatabaseHas('gate_event_flags', ['reason' => 'non_school_id']);
});

it('sends a National ID of an unknown person to the guard as a visitor', function () {
    wrongIdFakeOcr(wrongIdNationalId('SANTOS', 'PEDRO'), 'national_id');

    wrongIdScan($this, 1)->assertOk()->assertJsonPath('result', 'pending');

    $this->assertDatabaseHas('gate_events', ['person_type' => 'visitor', 'status' => 'pending']);
});

it('keeps matching a National ID of a guardian as a visitor', function () {
    wrongIdFakeOcr(wrongIdNationalId('DE GUZMAN', 'ELENA'), 'national_id');

    wrongIdScan($this, 1)->assertOk()->assertJsonPath('result', 'pending');

    $this->assertDatabaseHas('gate_events', [
        'person_type' => 'visitor',
        'guardian_id' => Guardian::where('first_name', 'ELENA')->value('id'),
        'status' => 'pending',
    ]);
});

it('does not flag a National ID when two people share the name', function () {
    $original = Student::where('student_number', 'H24-0137')->firstOrFail();
    Model::unguarded(fn () => Student::create([
        'student_number' => 'H24-9999',
        'last_name' => $original->last_name,
        'first_name' => $original->first_name,
        'middle_name' => $original->middle_name,
        'suffix' => null,
        'sex' => 'male',
        'section_id' => $original->section_id,
    ]));
    wrongIdFakeOcr(wrongIdNationalId('DE GUZMAN', 'JUAN MIGUEL'), 'national_id');

    wrongIdScan($this, 1)->assertOk()->assertJsonPath('result', 'pending');

    $this->assertDatabaseHas('gate_events', ['person_type' => 'visitor']);
});

it('does not flag a National ID that carries an inactive student name', function () {
    Student::where('student_number', 'H24-0137')->update(['enrollment_status' => 'inactive']);
    wrongIdFakeOcr(wrongIdNationalId('DE GUZMAN', 'JUAN MIGUEL'), 'national_id');

    wrongIdScan($this, 1)->assertOk()->assertJsonPath('result', 'pending');

    $this->assertDatabaseHas('gate_events', ['person_type' => 'visitor']);
});

it('accepts another school phrase from the configuration', function () {
    config(['verifigate.school.id_text' => ['SAMPLE SCHOOL']]);
    wrongIdFakeOcr([wrongIdLine('SAMPLE SCHOOL', 0.99), ...wrongIdStudentCard(false)], 'unknown');

    wrongIdScan($this, 1)->assertOk()->assertJsonPath('result', 'approved');
});

it('shows the flagged screen to the student and the reason to the guard', function () {
    wrongIdFakeOcr(wrongIdStudentCard(false), 'lc_card');
    wrongIdScan($this)->assertOk();
    $this->actingAs(User::factory()->create());

    $this->getJson('/gate/screen-state')->assertOk()
        ->assertJsonPath('screen', 'flagged')
        ->assertJsonMissingPath('flags');

    $this->getJson('/gate/state')->assertOk()
        ->assertJsonPath('mode', 'result')
        ->assertJsonPath('current.flags.0.code', 'non_school_id');
});

it('does not let the guard decide a flagged wrong ID', function () {
    wrongIdFakeOcr(wrongIdStudentCard(false), 'lc_card');
    $id = wrongIdScan($this)->json('event_id');
    $this->actingAs(User::factory()->create());

    $this->postJson("/gate/events/{$id}/decision", ['decision' => 'approve'])->assertStatus(409);
});
