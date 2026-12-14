<?php

use App\Models\AccountAuditLog;
use App\Models\Employee;
use App\Models\Faculty;
use App\Models\User;
use Illuminate\Support\Facades\DB;

function accountUpdateOwner(string $kind = 'employee', string $last = 'OWNER', string $first = 'TEST'): Faculty|Employee
{
    static $count = 0;
    $count++;

    $attributes = ['employee_no' => sprintf('U-%04d', $count), 'last_name' => $last, 'first_name' => $first];

    return $kind === 'faculty'
        ? Faculty::unguarded(fn () => Faculty::create($attributes))
        : Employee::unguarded(fn () => Employee::create($attributes));
}

function accountUpdateAccount(string $type = 'guard', ?Faculty $faculty = null, array $attributes = []): User
{
    $owner = $faculty ?? accountUpdateOwner($type === 'faculty' ? 'faculty' : 'employee');
    $state = ['guard' => 'guard', 'faculty' => 'faculty', 'admin' => 'admin'][$type];

    return User::factory()->{$state}()->ownedBy($owner)->create($attributes);
}

function accountUpdatePut(User $actor, User $target, array $data)
{
    return test()->actingAs($actor)->from(route('accounts.index'))->put(route('accounts.update', $target), $data);
}

function accountUpdateData(User $target, array $overrides = []): array
{
    return [
        'username' => $target->username,
        'account_type' => $target->account_type->value,
        'owner_id' => $target->owner_id,
        ...$overrides,
    ];
}

function accountUpdateDelegate(string ...$keys): User
{
    $delegate = User::factory()->guard()->create();

    foreach ($keys as $key) {
        DB::table('user_permissions')->insert(['user_id' => $delegate->id, 'permission' => $key, 'allowed' => true]);
    }

    return $delegate;
}

it('requires the edit permission', function () {
    $target = accountUpdateAccount();

    accountUpdatePut(User::factory()->faculty()->create(), $target, accountUpdateData($target))->assertForbidden();
    accountUpdatePut(accountUpdateDelegate('accounts.view'), $target, accountUpdateData($target))->assertForbidden();
});

it('changes the username and records it', function () {
    $admin = User::factory()->admin()->create();
    $target = accountUpdateAccount('guard', null, ['username' => 'old.name']);

    accountUpdatePut($admin, $target, accountUpdateData($target, ['username' => 'new.name']))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $log = AccountAuditLog::query()->sole();

    expect($target->fresh()->username)->toBe('new.name')
        ->and($log->action->value)->toBe('account.edited')
        ->and($log->details)->toBe(['changes' => ['username' => ['from' => 'old.name', 'to' => 'new.name']]]);
});

it('does nothing when nothing changed', function () {
    $admin = User::factory()->admin()->create();
    $target = accountUpdateAccount();

    accountUpdatePut($admin, $target, accountUpdateData($target))->assertSessionHasNoErrors();

    expect(AccountAuditLog::query()->count())->toBe(0);
});

it('moves the account to another owner and refreshes its name', function () {
    $admin = User::factory()->admin()->create();
    $target = accountUpdateAccount('guard', null, ['name' => 'Old Name']);
    $oldOwnerId = $target->owner_id;
    $newOwner = accountUpdateOwner('employee', 'NEWBIE', 'NEW PERSON');

    accountUpdatePut($admin, $target, accountUpdateData($target, ['owner_id' => $newOwner->id]))
        ->assertSessionHasNoErrors();

    $fresh = $target->fresh();

    expect($fresh->owner_id)->toBe($newOwner->id)
        ->and($fresh->name)->toBe('New Person Newbie')
        ->and(AccountAuditLog::query()->sole()->details['changes']['owner']['to'])->toBe('NEWBIE, NEW PERSON');

    $this->actingAs($admin)->getJson(route('accounts.owners', ['type' => 'guard']))
        ->assertJsonFragment(['id' => $oldOwnerId]);
});

it('rejects an owner that is inactive, taken or of the wrong kind', function () {
    $admin = User::factory()->admin()->create();
    $target = accountUpdateAccount();
    $other = accountUpdateAccount();

    accountUpdatePut($admin, $target, accountUpdateData($target, ['owner_id' => $other->owner_id]))
        ->assertSessionHasErrors('owner_id');

    $inactive = accountUpdateOwner();
    $inactive->forceFill(['status' => 'inactive'])->save();
    accountUpdatePut($admin, $target, accountUpdateData($target, ['owner_id' => $inactive->id]))
        ->assertSessionHasErrors('owner_id');

    accountUpdatePut($admin, $target, accountUpdateData($target, ['account_type' => 'faculty']))
        ->assertSessionHasErrors('owner_id');
});

it('changes the account type, clears permission differences and records it', function () {
    $admin = User::factory()->admin()->create();
    $target = accountUpdateAccount('guard');
    DB::table('user_permissions')->insert([
        ['user_id' => $target->id, 'permission' => 'student_records.view', 'allowed' => true],
        ['user_id' => $target->id, 'permission' => 'gate.turnstile', 'allowed' => false],
    ]);
    $faculty = accountUpdateOwner('faculty', 'REYES', 'CARLA');

    accountUpdatePut($admin, $target, accountUpdateData($target, [
        'account_type' => 'faculty', 'owner_id' => $faculty->id,
    ]))->assertSessionHasNoErrors();

    $fresh = $target->fresh();
    $entry = AccountAuditLog::query()->where('action', 'account.type_changed')->sole();

    expect($fresh->account_type->value)->toBe('faculty')
        ->and($fresh->owner_type)->toBe('faculty')
        ->and($fresh->name)->toBe('Carla Reyes')
        ->and(DB::table('user_permissions')->where('user_id', $target->id)->count())->toBe(0)
        ->and($entry->details)->toBe(['from' => 'guard', 'to' => 'faculty', 'permission_differences_cleared' => 2]);
});

it('lets an account switch between admin and guard while keeping its owner', function () {
    $admin = User::factory()->admin()->create();
    $target = accountUpdateAccount('guard', null, ['name' => 'Kept Name']);

    accountUpdatePut($admin, $target, accountUpdateData($target, ['account_type' => 'admin']))
        ->assertSessionHasNoErrors();

    $fresh = $target->fresh();

    expect($fresh->account_type->value)->toBe('admin')
        ->and($fresh->name)->toBe('Kept Name')
        ->and(AccountAuditLog::query()->where('action', 'account.type_changed')->count())->toBe(1)
        ->and(AccountAuditLog::query()->where('action', 'account.edited')->count())->toBe(0);
});

it('never lets an account change its own type', function () {
    $admin = accountUpdateAccount('admin');

    accountUpdatePut($admin, $admin, accountUpdateData($admin, ['account_type' => 'guard']))
        ->assertSessionHasErrors('account_type');

    expect($admin->fresh()->account_type->value)->toBe('admin');
});

it('lets an account change its own username', function () {
    $admin = accountUpdateAccount('admin', null, ['username' => 'my.old']);

    accountUpdatePut($admin, $admin, accountUpdateData($admin, ['username' => 'my.new']))
        ->assertSessionHasNoErrors();

    expect($admin->fresh()->username)->toBe('my.new');
});

it('only lets an admin edit or create an admin', function () {
    $delegate = accountUpdateDelegate('accounts.view', 'accounts.edit');
    $adminAccount = accountUpdateAccount('admin');
    $guard = accountUpdateAccount('guard');

    accountUpdatePut($delegate, $adminAccount, accountUpdateData($adminAccount, ['username' => 'hijacked']))
        ->assertForbidden();
    accountUpdatePut($delegate, $guard, accountUpdateData($guard, ['account_type' => 'admin']))
        ->assertForbidden();

    expect($adminAccount->fresh()->username)->not->toBe('hijacked')
        ->and($guard->fresh()->account_type->value)->toBe('guard');
});

it('validates the username when editing', function () {
    $admin = User::factory()->admin()->create();
    $target = accountUpdateAccount('guard', null, ['username' => 'target.name']);
    accountUpdateAccount('guard', null, ['username' => 'other.name']);

    accountUpdatePut($admin, $target, accountUpdateData($target, ['username' => 'other.name']))
        ->assertSessionHasErrors('username');
    accountUpdatePut($admin, $target, accountUpdateData($target, ['username' => 'bad name']))
        ->assertSessionHasErrors('username');
    accountUpdatePut($admin, $target, accountUpdateData($target, ['username' => "x' OR '1'='1"]))
        ->assertSessionHasErrors('username');

    expect($target->fresh()->username)->toBe('target.name');
});

it('lets an admin edit a deactivated account', function () {
    $admin = User::factory()->admin()->create();
    $target = accountUpdateAccount('guard', null, ['username' => 'sleeping', 'deactivated_at' => now()]);

    accountUpdatePut($admin, $target, accountUpdateData($target, ['username' => 'still.sleeping']))
        ->assertSessionHasNoErrors();

    expect($target->fresh()->username)->toBe('still.sleeping')
        ->and($target->fresh()->isActive())->toBeFalse();
});
