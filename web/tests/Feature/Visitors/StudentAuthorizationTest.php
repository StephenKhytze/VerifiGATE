<?php

use App\Models\Guardian;
use App\Models\PickupAuthorization;
use App\Models\SchoolYear;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\GateDemoSeeder;
use Illuminate\Database\Eloquent\Model;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['inertia.testing.ensure_pages_exist' => false]);   // the page files arrive with stage 8b
    $this->withoutVite();
    $this->seed(GateDemoSeeder::class);
});

function studentAuthStudent(string $number): Student
{
    return Student::where('student_number', $number)->firstOrFail();
}

function studentAuthGuardian(string $first, bool $active = true): Guardian
{
    return Model::unguarded(fn () => Guardian::create([
        'last_name' => 'STUDENTAUTH',
        'first_name' => $first,
        'mobile_number' => '09000000006',   // FAKE
        'is_active' => $active,
    ]));
}

function studentAuthElemStudent(string $number, string $status = 'active'): Student
{
    $section = Model::unguarded(fn () => Section::create([
        'school_year_id' => SchoolYear::where('is_current', true)->value('id'),
        'level' => 'elem',
        'year_or_grade' => 3,
        'name' => 'Test elem',
    ]));

    return Model::unguarded(fn () => Student::create([
        'student_number' => $number,
        'last_name' => 'ELEMSTUDENT',
        'first_name' => 'PAT',
        'middle_name' => 'X',
        'suffix' => null,
        'sex' => 'male',
        'section_id' => $section->id,
        'enrollment_status' => $status,
    ]));
}

function studentAuthAdd($test, Student $student, Guardian $guardian, ?string $relationship = 'Aunt')
{
    return $test->post("/visitors/students/{$student->id}/authorizations", [
        'guardian_id' => $guardian->id,
        'relationship' => $relationship,
    ]);
}

// List

it('lists only students who could be collected today', function () {
    studentAuthElemStudent('E24-9501');
    studentAuthElemStudent('E24-9502', 'inactive');
    $this->actingAs(User::factory()->create());

    // Four seeded junior-high students plus the one active elementary student
    $this->get('/visitors/students')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('visitors/students/index')
        ->where('students.meta.total', 5)
        ->where('options.levels.0.value', 'elem'));
});

it('filters the list by level and searches by name or number', function () {
    studentAuthElemStudent('E24-9501');
    $this->actingAs(User::factory()->create());

    $this->get('/visitors/students?level=elem')->assertInertia(fn (Assert $page) => $page
        ->where('students.meta.total', 1)->where('students.data.0.student_number', 'E24-9501'));
    $this->get('/visitors/students?search=guzman')->assertInertia(fn (Assert $page) => $page
        ->where('students.meta.total', 1)->where('students.data.0.student_number', 'H24-0137'));
    $this->get('/visitors/students?search=H24-9001')->assertInertia(fn (Assert $page) => $page
        ->where('students.meta.total', 1));
});

it('shows how many authorizations each student has', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/visitors/students?search=H24-0137')->assertInertia(fn (Assert $page) => $page
        ->where('students.data.0.authorizations', 1)->where('students.data.0.max', 3));
});

// Panel

it('shows a student panel with the assigned guardian marked', function () {
    $student = studentAuthStudent('H24-0137');
    $this->actingAs(User::factory()->create());

    $this->get("/visitors/students/{$student->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('visitors/students/show')
        ->where('student.student_number', 'H24-0137')
        ->where('limit.used', 1)
        ->where('limit.max', 3)
        ->has('authorizations', 1)
        ->where('authorizations.0.assigned', true)
        ->where('authorizations.0.guardian_active', true)
        ->missing('authorizations.0.mobile_number'));
});

it('has no panel for a senior-high or college student', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/visitors/students/' . studentAuthStudent('H24-9004')->id)->assertNotFound();
    $this->get('/visitors/students/' . studentAuthStudent('C24-9001')->id)->assertNotFound();
});

it('lets a guard view the list and panel but not the picker', function () {
    $student = studentAuthStudent('H24-0137');
    $this->actingAs(User::factory()->guard()->create());

    $this->get('/visitors/students')->assertOk();
    $this->get("/visitors/students/{$student->id}")->assertOk();
    $this->getJson("/visitors/students/{$student->id}/guardians")->assertForbidden();
});

// Guardian picker

it('offers only active guardians who are not already authorized', function () {
    $student = studentAuthStudent('H24-0137');
    $available = studentAuthGuardian('AVAILABLE');
    studentAuthGuardian('DEACTIVATED', false);
    $this->actingAs(User::factory()->create());

    $ids = collect($this->getJson("/visitors/students/{$student->id}/guardians")->assertOk()->json('data'))->pluck('id');

    expect($ids)->toContain($available->id)
        ->and($ids)->not->toContain(Guardian::where('first_name', 'ELENA')->value('id'))
        ->and($ids)->not->toContain(Guardian::where('first_name', 'DEACTIVATED')->value('id'));

    $found = $this->getJson("/visitors/students/{$student->id}/guardians?search=availab")->json('data');
    expect($found)->toHaveCount(1);
});

// Add and remove

it('adds an authorization and logs it', function () {
    $admin = User::factory()->create();
    $student = studentAuthStudent('H24-9001');
    $guardian = studentAuthGuardian('AUNT');
    $this->actingAs($admin);

    studentAuthAdd($this, $student, $guardian)->assertRedirect();

    $this->assertDatabaseHas('pickup_authorizations', [
        'guardian_id' => $guardian->id,
        'student_id' => $student->id,
        'relationship' => 'Aunt',
        'is_active' => true,
        'notify_on_entry' => false,
    ]);
    $this->assertDatabaseHas('visitor_audit_logs', ['action' => 'authorization_added', 'actor_id' => $admin->id]);
});

it('reports each pickup rule as an authorization error', function () {
    $student = studentAuthStudent('H24-9001');
    $this->actingAs(User::factory()->create());
    foreach (['A', 'B', 'C'] as $name) {
        studentAuthAdd($this, $student, studentAuthGuardian($name))->assertRedirect();
    }

    studentAuthAdd($this, $student, studentAuthGuardian('D'))->assertSessionHasErrors('authorization');
    studentAuthAdd($this, studentAuthStudent('H24-9004'), studentAuthGuardian('E'))->assertSessionHasErrors('authorization');
    studentAuthAdd($this, studentAuthStudent('H24-9002'), studentAuthGuardian('F', false))->assertSessionHasErrors('authorization');

    expect(PickupAuthorization::where('student_id', $student->id)->count())->toBe(3);
});

it('refuses an unknown guardian', function () {
    $student = studentAuthStudent('H24-9001');
    $this->actingAs(User::factory()->create());

    $this->post("/visitors/students/{$student->id}/authorizations", ['guardian_id' => 999999])
        ->assertSessionHasErrors('guardian_id');
});

it('removes an authorization and logs it', function () {
    $admin = User::factory()->create();
    $student = studentAuthStudent('H24-9001');
    $guardian = studentAuthGuardian('AUNT');
    $this->actingAs($admin);
    studentAuthAdd($this, $student, $guardian);
    $row = PickupAuthorization::where('guardian_id', $guardian->id)->firstOrFail();

    $this->post("/visitors/authorizations/{$row->id}/remove")->assertRedirect();

    expect($row->fresh()->is_active)->toBeFalse();
    $this->assertDatabaseHas('visitor_audit_logs', ['action' => 'authorization_removed', 'actor_id' => $admin->id]);
});

it('refuses to remove the assigned guardian', function () {
    $assigned = PickupAuthorization::where('notify_on_entry', true)->firstOrFail();
    $this->actingAs(User::factory()->create());

    $this->post("/visitors/authorizations/{$assigned->id}/remove")->assertSessionHasErrors('authorization');

    expect($assigned->fresh()->is_active)->toBeTrue();
});

it('refuses a guard who tries to add or remove', function () {
    $student = studentAuthStudent('H24-9001');
    $assigned = PickupAuthorization::where('notify_on_entry', true)->firstOrFail();
    $this->actingAs(User::factory()->guard()->create());

    studentAuthAdd($this, $student, studentAuthGuardian('A'))->assertForbidden();
    $this->post("/visitors/authorizations/{$assigned->id}/remove")->assertForbidden();
});
