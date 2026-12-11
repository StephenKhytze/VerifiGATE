<?php

use App\Enums\Accounts\Permission;
use App\Enums\Accounts\PermissionSection;
use App\Models\AccountAuditLog;
use App\Models\User;
use App\Services\Accounts\PermissionResolver;
use Illuminate\Support\Facades\DB;

function permissionsTestKeys(User $user): array
{
    return app(PermissionResolver::class)
        ->effective($user)
        ->map(fn (Permission $permission) => $permission->value)
        ->all();
}

function permissionsTestGrant(User $user, string ...$keys): void
{
    foreach ($keys as $key) {
        DB::table('user_permissions')->insert([
            'user_id' => $user->id, 'permission' => $key, 'allowed' => true,
        ]);
    }
}

/** A guard who may open the modal and edit permissions, like a delegate. */
function permissionsTestDelegate(): User
{
    $delegate = User::factory()->guard()->create();
    permissionsTestGrant($delegate, 'accounts.view', 'accounts.manage_permissions');

    return $delegate;
}

function permissionsTestShow(User $actor, User $target)
{
    return test()->actingAs($actor)->getJson(route('accounts.permissions.show', $target));
}

function permissionsTestPut(User $actor, User $target, array $permissions)
{
    return test()->actingAs($actor)
        ->from(route('accounts.index'))
        ->put(route('accounts.permissions.update', $target), ['permissions' => $permissions]);
}

function permissionsTestItem(array $payload, string $key): array
{
    return collect($payload['sections'])
        ->flatMap(fn (array $section) => $section['permissions'])
        ->firstWhere('key', $key);
}

it('keeps guests and plain accounts out of the modal data', function () {
    $target = User::factory()->guard()->create();

    $this->getJson(route('accounts.permissions.show', $target))->assertUnauthorized();
    permissionsTestShow(User::factory()->faculty()->create(), $target)->assertForbidden();
    permissionsTestShow(User::factory()->guard()->create(), $target)->assertForbidden();
});

it('returns every section and permission with the account\'s state', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->guard()->create(['username' => 'a.guard', 'name' => 'A Guard']);
    DB::table('user_permissions')->insert([
        'user_id' => $target->id, 'permission' => 'gate.manual_entry', 'allowed' => false,
    ]);

    $payload = permissionsTestShow($admin, $target)->assertOk()->json();

    expect(collect($payload['sections'])->pluck('label')->all())
        ->toBe(collect(PermissionSection::cases())->map->label()->all())
        ->and(collect($payload['sections'])->sum(fn ($section) => count($section['permissions'])))
        ->toBe(count(Permission::cases()))
        ->and($payload['account'])->toMatchArray([
            'id' => $target->id, 'username' => 'a.guard', 'owner' => 'A Guard',
            'account_type' => 'guard', 'account_type_label' => 'Guard',
            'is_self' => false, 'is_active' => true,
        ]);

    $revoked = permissionsTestItem($payload, 'gate.manual_entry');
    $kept = permissionsTestItem($payload, 'gate.guard_screen');
    $never = permissionsTestItem($payload, 'accounts.view');

    expect($revoked['granted'])->toBeFalse()
        ->and($revoked['role_default'])->toBeTrue()
        ->and($kept['granted'])->toBeTrue()
        ->and($never['granted'])->toBeFalse()
        ->and($never['role_default'])->toBeFalse();
});

it('says who may edit', function () {
    $admin = User::factory()->admin()->create();
    $guard = User::factory()->guard()->create();
    $viewOnly = User::factory()->guard()->create();
    permissionsTestGrant($viewOnly, 'accounts.view');
    $delegate = permissionsTestDelegate();

    expect(permissionsTestShow($admin, $guard)->json('can_edit'))->toBeTrue()
        ->and(permissionsTestShow($viewOnly, $guard)->json('can_edit'))->toBeFalse()
        ->and(permissionsTestShow($delegate, $guard)->json('can_edit'))->toBeTrue()
        ->and(permissionsTestShow($delegate, $admin)->json('can_edit'))->toBeFalse();
});

it('locks the viewer\'s own access permissions', function () {
    $admin = User::factory()->admin()->create();

    $payload = permissionsTestShow($admin, $admin)->json();

    expect(permissionsTestItem($payload, 'accounts.view')['locked'])->toBeTrue()
        ->and(permissionsTestItem($payload, 'accounts.manage_permissions')['locked'])->toBeTrue()
        ->and(permissionsTestItem($payload, 'gate.view_logs')['locked'])->toBeFalse();

    $other = User::factory()->guard()->create();

    expect(permissionsTestItem(permissionsTestShow($admin, $other)->json(), 'accounts.view')['locked'])
        ->toBeFalse();
});

it('tells a delegate which permissions they could grant', function () {
    $delegate = permissionsTestDelegate();
    $target = User::factory()->guard()->create();

    $payload = permissionsTestShow($delegate, $target)->json();

    expect(permissionsTestItem($payload, 'gate.guard_screen')['can_grant'])->toBeTrue()
        ->and(permissionsTestItem($payload, 'student_records.manage')['can_grant'])->toBeFalse();
});

it('forbids saving without the manage permission', function () {
    $target = User::factory()->guard()->create();
    $viewOnly = User::factory()->guard()->create();
    permissionsTestGrant($viewOnly, 'accounts.view');

    permissionsTestPut($viewOnly, $target, [])->assertForbidden();
    permissionsTestPut(User::factory()->faculty()->create(), $target, [])->assertForbidden();
});

it('stores nothing when the set matches the role default', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->guard()->create();

    permissionsTestPut($admin, $target, config('verifigate.accounts.role_defaults.guard'))
        ->assertSessionHasNoErrors();

    expect(DB::table('user_permissions')->where('user_id', $target->id)->count())->toBe(0)
        ->and(AccountAuditLog::query()->count())->toBe(0);
});

it('stores only the differences from the role default', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->guard()->create();
    $sent = array_values(array_diff(
        [...config('verifigate.accounts.role_defaults.guard'), 'student_records.view'],
        ['gate.turnstile'],
    ));

    permissionsTestPut($admin, $target, $sent)->assertSessionHasNoErrors()->assertRedirect();

    $rows = DB::table('user_permissions')->where('user_id', $target->id)->pluck('allowed', 'permission')->all();

    expect($rows)->toHaveCount(2)
        ->and((bool) $rows['student_records.view'])->toBeTrue()
        ->and((bool) $rows['gate.turnstile'])->toBeFalse()
        ->and(permissionsTestKeys($target))->toEqualCanonicalizing($sent);
});

it('clears the differences when the set returns to the default', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->guard()->create();
    $defaults = config('verifigate.accounts.role_defaults.guard');

    permissionsTestPut($admin, $target, [...$defaults, 'student_records.view']);
    permissionsTestPut($admin, $target, $defaults);

    expect(DB::table('user_permissions')->where('user_id', $target->id)->count())->toBe(0);
});

it('writes one audit entry listing what was added and removed', function () {
    $admin = User::factory()->admin()->create(['username' => 'the.admin']);
    $target = User::factory()->guard()->create(['username' => 'the.guard']);
    $sent = array_values(array_diff(
        [...config('verifigate.accounts.role_defaults.guard'), 'student_records.view'],
        ['gate.turnstile'],
    ));

    permissionsTestPut($admin, $target, $sent);

    $log = AccountAuditLog::query()->sole();

    expect($log->action->value)->toBe('permissions.changed')
        ->and($log->actor_id)->toBe($admin->id)
        ->and($log->subject_id)->toBe($target->id)
        ->and($log->details)->toBe([
            'added' => ['student_records.view'],
            'removed' => ['gate.turnstile'],
        ]);
});

it('rejects unknown, repeated and malformed permission lists', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->guard()->create();

    permissionsTestPut($admin, $target, ['bogus.key'])->assertSessionHasErrors('permissions.0');
    permissionsTestPut($admin, $target, ['gate.turnstile', 'gate.turnstile'])->assertSessionHasErrors('permissions.0');
    permissionsTestPut($admin, $target, ["' OR 1=1 --"])->assertSessionHasErrors('permissions.0');

    $this->actingAs($admin)
        ->from(route('accounts.index'))
        ->put(route('accounts.permissions.update', $target), [])
        ->assertSessionHasErrors('permissions');

    expect(DB::table('user_permissions')->where('user_id', $target->id)->count())->toBe(0)
        ->and(AccountAuditLog::query()->count())->toBe(0);
});

it('does not let an account remove its own access permissions', function () {
    $admin = User::factory()->admin()->create();
    $all = collect(Permission::cases())->map(fn (Permission $p) => $p->value);

    permissionsTestPut($admin, $admin, $all->reject(fn ($key) => $key === 'accounts.manage_permissions')->all())
        ->assertSessionHasErrors('permissions');
    permissionsTestPut($admin, $admin, $all->reject(fn ($key) => $key === 'accounts.view')->all())
        ->assertSessionHasErrors('permissions');

    expect(permissionsTestKeys($admin))->toHaveCount(count(Permission::cases()))
        ->and(AccountAuditLog::query()->count())->toBe(0);
});

it('lets an account change its other permissions', function () {
    $admin = User::factory()->admin()->create();
    $without = collect(Permission::cases())
        ->map(fn (Permission $p) => $p->value)
        ->reject(fn ($key) => $key === 'gate.view_logs')
        ->all();

    permissionsTestPut($admin, $admin, $without)->assertSessionHasNoErrors();

    expect(permissionsTestKeys($admin))->not->toContain('gate.view_logs')
        ->toContain('accounts.manage_permissions');
});

it('does not let a delegate grant what they do not hold', function () {
    $delegate = permissionsTestDelegate();
    $target = User::factory()->guard()->create();
    $defaults = config('verifigate.accounts.role_defaults.guard');

    permissionsTestPut($delegate, $target, [...$defaults, 'student_records.manage'])
        ->assertSessionHasErrors('permissions');

    expect(permissionsTestKeys($target))->not->toContain('student_records.manage')
        ->and(AccountAuditLog::query()->count())->toBe(0);
});

it('lets a delegate grant what they hold themselves', function () {
    $delegate = permissionsTestDelegate();
    $target = User::factory()->guard()->create();
    DB::table('user_permissions')->insert([
        'user_id' => $target->id, 'permission' => 'gate.manual_entry', 'allowed' => false,
    ]);

    permissionsTestPut($delegate, $target, config('verifigate.accounts.role_defaults.guard'))
        ->assertSessionHasNoErrors();

    expect(permissionsTestKeys($target))->toContain('gate.manual_entry');
});

it('only lets an admin edit an admin\'s permissions', function () {
    $delegate = permissionsTestDelegate();
    $admin = User::factory()->admin()->create();
    $everything = collect(Permission::cases())->map(fn (Permission $p) => $p->value)->all();

    permissionsTestPut($delegate, $admin, $everything)->assertForbidden();
    permissionsTestPut(User::factory()->admin()->create(), $admin, $everything)->assertSessionHasNoErrors();
});

it('lets an admin edit a deactivated account', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->guard()->deactivated()->create();

    permissionsTestPut($admin, $target, [...config('verifigate.accounts.role_defaults.guard'), 'events.manage'])
        ->assertSessionHasNoErrors();

    expect(DB::table('user_permissions')->where('user_id', $target->id)->count())->toBe(1);
});

it('returns 404 for a non-numeric account id', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->getJson('/accounts/abc/permissions')
        ->assertNotFound();
});
