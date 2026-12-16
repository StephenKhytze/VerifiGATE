<?php

use App\Models\Guardian;
use App\Models\PickupAuthorization;
use App\Models\SchoolYear;
use App\Models\Section;
use App\Models\Student;
use App\Services\Pickup\PickupRules;
use Database\Seeders\GateDemoSeeder;
use Illuminate\Database\Eloquent\Model;

beforeEach(function () {
    $this->seed(GateDemoSeeder::class);
});

function pickupGuardian(string $first = 'ALEX'): Guardian
{
    return Model::unguarded(fn () => Guardian::create([
        'last_name' => 'PICKUPTEST',
        'first_name' => $first,
        'mobile_number' => '09000000002',   // FAKE
    ]));
}

function pickupSection(string $level, ?SchoolYear $year = null): Section
{
    $yearId = $year?->id ?? SchoolYear::where('is_current', true)->value('id');

    return Model::unguarded(fn () => Section::create([
        'school_year_id' => $yearId,
        'level' => $level,
        'year_or_grade' => 3,
        'name' => 'Test ' . $level,
    ]));
}

function pickupStudent(
    string $number,
    Section $section,
    string $first = 'PAT',
    string $last = 'TESTSTUDENT',
    string $status = 'active',
): Student {
    return Model::unguarded(fn () => Student::create([
        'student_number' => $number,
        'last_name' => $last,
        'first_name' => $first,
        'middle_name' => 'X',
        'suffix' => null,
        'sex' => 'male',
        'section_id' => $section->id,
        'enrollment_status' => $status,
    ]));
}

function pickupAuthorize(Guardian $guardian, Student $student, bool $active = true, bool $notify = false): PickupAuthorization
{
    return Model::unguarded(fn () => PickupAuthorization::create([
        'guardian_id' => $guardian->id,
        'student_id' => $student->id,
        'relationship' => 'Relative',
        'is_active' => $active,
        'notify_on_entry' => $notify,
    ]));
}

function pickupNumbers(Guardian $guardian): array
{
    return (new PickupRules)->eligibleStudents($guardian)->pluck('student_number')->all();
}

// Eligibility

it('lists the junior-high student the seeded guardian may collect', function () {
    $elena = Guardian::where('first_name', 'ELENA')->firstOrFail();

    expect(pickupNumbers($elena))->toBe(['H24-0137']);
});

it('lists an elementary student', function () {
    $guardian = pickupGuardian();
    pickupAuthorize($guardian, pickupStudent('E24-9001', pickupSection('elem')));

    expect(pickupNumbers($guardian))->toBe(['E24-9001']);
});

it('leaves out senior-high and college students', function () {
    $guardian = pickupGuardian();
    foreach (['H24-9004', 'C24-9001'] as $number) {
        pickupAuthorize($guardian, Student::where('student_number', $number)->firstOrFail());
    }

    expect(pickupNumbers($guardian))->toBe([]);
});

it('leaves out a deactivated authorization', function () {
    $guardian = pickupGuardian();
    pickupAuthorize($guardian, pickupStudent('E24-9002', pickupSection('elem')), active: false);

    expect(pickupNumbers($guardian))->toBe([]);
});

it('leaves out a student who is not enrolled', function () {
    $guardian = pickupGuardian();
    pickupAuthorize($guardian, pickupStudent('E24-9003', pickupSection('elem'), status: 'inactive'));

    expect(pickupNumbers($guardian))->toBe([]);
});

it('leaves out a student whose section belongs to another school year', function () {
    $old = Model::unguarded(fn () => SchoolYear::create([
        'label' => '2025-2026 (TEST)',
        'starts_on' => '2025-06-01',
        'ends_on' => '2026-03-31',
        'is_current' => false,
    ]));
    $guardian = pickupGuardian();
    pickupAuthorize($guardian, pickupStudent('E24-9004', pickupSection('elem', $old)));

    expect(pickupNumbers($guardian))->toBe([]);
});

it('lists several students in name order', function () {
    $guardian = pickupGuardian();
    $section = pickupSection('elem');
    pickupAuthorize($guardian, pickupStudent('E24-9010', $section, 'BEN', 'ZAMORA'));
    pickupAuthorize($guardian, pickupStudent('E24-9011', $section, 'ANA', 'ABAD'));
    pickupAuthorize($guardian, pickupStudent('E24-9012', $section, 'CARLO', 'ABAD'));

    expect(pickupNumbers($guardian))->toBe(['E24-9011', 'E24-9012', 'E24-9010']);
});

it('lists nobody for a guardian with no authorizations', function () {
    expect(pickupNumbers(pickupGuardian()))->toBe([]);
});

it('follows the configured levels', function () {
    config(['verifigate.pickup.eligible_levels' => ['junior_high']]);
    $guardian = pickupGuardian();
    pickupAuthorize($guardian, pickupStudent('E24-9005', pickupSection('elem')));
    pickupAuthorize($guardian, Student::where('student_number', 'H24-0137')->firstOrFail());

    expect(pickupNumbers($guardian))->toBe(['H24-0137']);
});

// Cap

it('counts only active authorizations', function () {
    $student = pickupStudent('E24-9020', pickupSection('elem'));
    pickupAuthorize(pickupGuardian('A'), $student);
    pickupAuthorize(pickupGuardian('B'), $student, active: false);

    expect((new PickupRules)->activeAuthorizationCount($student))->toBe(1);
});

it('allows another authorization under the cap', function () {
    $student = pickupStudent('E24-9021', pickupSection('elem'));
    pickupAuthorize(pickupGuardian('A'), $student);
    pickupAuthorize(pickupGuardian('B'), $student);

    expect((new PickupRules)->canAddAuthorization($student))->toBeTrue();
});

it('refuses another authorization at the cap', function () {
    $student = pickupStudent('E24-9022', pickupSection('elem'));
    foreach (['A', 'B', 'C'] as $name) {
        pickupAuthorize(pickupGuardian($name), $student);
    }

    expect((new PickupRules)->canAddAuthorization($student))->toBeFalse();
});

it('frees a slot when an authorization is deactivated', function () {
    $student = pickupStudent('E24-9023', pickupSection('elem'));
    $rows = collect(['A', 'B', 'C'])->map(fn ($name) => pickupAuthorize(pickupGuardian($name), $student));
    PickupAuthorization::whereKey($rows->first()->id)->update(['is_active' => false]);

    expect((new PickupRules)->canAddAuthorization($student))->toBeTrue();
});

it('counts the assigned guardian toward the cap', function () {
    $student = pickupStudent('E24-9024', pickupSection('elem'));
    pickupAuthorize(pickupGuardian('A'), $student, notify: true);
    pickupAuthorize(pickupGuardian('B'), $student);
    pickupAuthorize(pickupGuardian('C'), $student);

    expect((new PickupRules)->canAddAuthorization($student))->toBeFalse();
});

it('follows the configured cap', function () {
    config(['verifigate.pickup.max_authorizations' => 1]);
    $student = pickupStudent('E24-9025', pickupSection('elem'));
    pickupAuthorize(pickupGuardian('A'), $student);

    expect((new PickupRules)->canAddAuthorization($student))->toBeFalse();
});
