<?php

use App\Models\Guardian;
use App\Models\PickupAuthorization;
use App\Models\Student;
use App\Models\User;
use App\Models\VisitorAuditLog;
use App\Services\Pickup\PickupAuthorizationManager;
use App\Services\Pickup\PickupRuleViolation;
use App\Services\Pickup\PickupRules;
use Database\Seeders\GateDemoSeeder;
use Illuminate\Database\Eloquent\Model;

beforeEach(function () {
    $this->seed(GateDemoSeeder::class);
});

function authManager(): PickupAuthorizationManager
{
    return app(PickupAuthorizationManager::class);
}

function authGuardian(string $first): Guardian
{
    return Model::unguarded(fn () => Guardian::create(['last_name' => 'AUTHTEST', 'first_name' => $first]));
}

function authStudent(string $number = 'H24-9001'): Student
{
    return Student::where('student_number', $number)->firstOrFail();
}

function authExpectViolation(callable $action, string $reason): void
{
    try {
        $action();
    } catch (PickupRuleViolation $e) {
        expect($e->reason)->toBe($reason);

        return;
    }

    throw new RuntimeException("Expected a {$reason} violation.");
}

it('adds an authorization without touching the assigned guardian flag', function () {
    $admin = User::factory()->create();
    $guardian = authGuardian('AUNT');
    $student = authStudent();

    authManager()->add($admin, $guardian, $student, '  Aunt ');

    $this->assertDatabaseHas('pickup_authorizations', [
        'guardian_id' => $guardian->id,
        'student_id' => $student->id,
        'relationship' => 'Aunt',
        'is_active' => true,
        'notify_on_entry' => false,
    ]);
    $this->assertDatabaseHas('visitor_audit_logs', [
        'action' => 'authorization_added',
        'actor_id' => $admin->id,
        'guardian_id' => $guardian->id,
        'student_id' => $student->id,
    ]);
});

it('refuses a fourth active authorization', function () {
    $admin = User::factory()->create();
    $student = authStudent();
    foreach (['A', 'B', 'C'] as $name) {
        authManager()->add($admin, authGuardian($name), $student);
    }

    authExpectViolation(fn () => authManager()->add($admin, authGuardian('D'), $student), PickupRuleViolation::CAP_REACHED);

    expect(PickupAuthorization::where('student_id', $student->id)->count())->toBe(3)
        ->and(VisitorAuditLog::where('action', 'authorization_added')->count())->toBe(3);
});

it('counts the assigned guardian toward the cap', function () {
    $admin = User::factory()->create();
    $student = authStudent('H24-0137');   // already has the assigned guardian
    authManager()->add($admin, authGuardian('A'), $student);
    authManager()->add($admin, authGuardian('B'), $student);

    authExpectViolation(fn () => authManager()->add($admin, authGuardian('C'), $student), PickupRuleViolation::CAP_REACHED);
});

it('refuses a duplicate active authorization', function () {
    $admin = User::factory()->create();
    $guardian = authGuardian('A');
    $student = authStudent();
    authManager()->add($admin, $guardian, $student);

    authExpectViolation(fn () => authManager()->add($admin, $guardian, $student), PickupRuleViolation::ALREADY_AUTHORIZED);
});

it('restores a removed authorization instead of creating a second row', function () {
    $admin = User::factory()->create();
    $guardian = authGuardian('A');
    $student = authStudent();
    authManager()->add($admin, $guardian, $student, 'Aunt');
    authManager()->remove($admin, PickupAuthorization::where('guardian_id', $guardian->id)->firstOrFail());

    authManager()->add($admin, $guardian, $student, 'Grandmother');

    $rows = PickupAuthorization::where('guardian_id', $guardian->id)->where('student_id', $student->id)->get();
    expect($rows)->toHaveCount(1)
        ->and($rows->first()->is_active)->toBeTrue()
        ->and($rows->first()->relationship)->toBe('Grandmother')
        ->and(VisitorAuditLog::where('action', 'authorization_added')->count())->toBe(2)
        ->and(VisitorAuditLog::where('action', 'authorization_removed')->count())->toBe(1);
});

it('refuses a student who is not in an eligible level', function () {
    authExpectViolation(
        fn () => authManager()->add(User::factory()->create(), authGuardian('A'), authStudent('H24-9004')),
        PickupRuleViolation::NOT_ELIGIBLE_LEVEL,
    );
});

it('refuses a deactivated guardian', function () {
    $guardian = authGuardian('A');
    Guardian::whereKey($guardian->id)->update(['is_active' => false]);

    authExpectViolation(
        fn () => authManager()->add(User::factory()->create(), $guardian, authStudent()),
        PickupRuleViolation::GUARDIAN_INACTIVE,
    );
});

it('frees a slot when an authorization is removed', function () {
    $admin = User::factory()->create();
    $student = authStudent();
    foreach (['A', 'B', 'C'] as $name) {
        authManager()->add($admin, authGuardian($name), $student);
    }

    authManager()->remove($admin, PickupAuthorization::where('student_id', $student->id)->firstOrFail());

    expect(app(PickupRules::class)->canAddAuthorization($student))->toBeTrue()
        ->and(VisitorAuditLog::where('action', 'authorization_removed')->count())->toBe(1);
});

it('logs a removal only once', function () {
    $admin = User::factory()->create();
    $guardian = authGuardian('A');
    authManager()->add($admin, $guardian, authStudent());
    $row = PickupAuthorization::where('guardian_id', $guardian->id)->firstOrFail();

    authManager()->remove($admin, $row);
    authManager()->remove($admin, $row);

    expect(VisitorAuditLog::where('action', 'authorization_removed')->count())->toBe(1);
});

it('refuses to remove the assigned guardian', function () {
    $assigned = PickupAuthorization::where('notify_on_entry', true)->firstOrFail();

    authExpectViolation(
        fn () => authManager()->remove(User::factory()->create(), $assigned),
        PickupRuleViolation::ASSIGNED_GUARDIAN,
    );

    expect($assigned->fresh()->is_active)->toBeTrue();
});
