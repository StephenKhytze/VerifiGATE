<?php

use App\Enums\Accounts\AccountType;
use App\Models\Employee;
use App\Models\Faculty;
use App\Models\User;
use Illuminate\Database\QueryException;

function accountFieldsTestEmployee(string $number = 'EMP-8001'): Employee
{
    return Employee::unguarded(fn () => Employee::create([
        'employee_no' => $number, 'last_name' => 'TEST', 'first_name' => 'EMPLOYEE',
    ]));
}

it('creates an active admin with a username by default', function () {
    $user = User::factory()->create();

    expect($user->account_type)->toBe(AccountType::Admin)
        ->and($user->username)->not->toBeNull()
        ->and($user->isActive())->toBeTrue()
        ->and($user->must_change_password)->toBeFalse();
});

it('supports factory states for each account type', function () {
    expect(User::factory()->faculty()->create()->account_type)->toBe(AccountType::Faculty)
        ->and(User::factory()->guard()->create()->account_type)->toBe(AccountType::Guard)
        ->and(User::factory()->deactivated()->create()->isActive())->toBeFalse()
        ->and(User::factory()->mustChangePassword()->create()->must_change_password)->toBeTrue();
});

it('requires a unique username', function () {
    User::factory()->create(['username' => 'same.name']);

    expect(fn () => User::factory()->create(['username' => 'same.name']))
        ->toThrow(QueryException::class);
});

it('allows an account without an email', function () {
    $user = User::factory()->create(['email' => null]);

    expect($user->fresh()->email)->toBeNull();
});

it('links a faculty account to a faculty record', function () {
    $faculty = Faculty::unguarded(fn () => Faculty::create([
        'employee_no' => 'FAC-8001', 'last_name' => 'TEST', 'first_name' => 'FACULTY',
    ]));

    $user = User::factory()->faculty()->ownedBy($faculty)->create();

    expect($user->owner_type)->toBe('faculty')
        ->and($user->owner)->toBeInstanceOf(Faculty::class)
        ->and($user->owner->is($faculty))->toBeTrue();
});

it('links an admin or guard account to an employee record', function () {
    $employee = accountFieldsTestEmployee();

    $user = User::factory()->guard()->ownedBy($employee)->create();

    expect($user->owner_type)->toBe('employee')
        ->and($user->owner->is($employee))->toBeTrue();
});

it('allows only one account per owner', function () {
    $employee = accountFieldsTestEmployee();
    User::factory()->admin()->ownedBy($employee)->create();

    expect(fn () => User::factory()->guard()->ownedBy($employee)->create())
        ->toThrow(QueryException::class);
});
