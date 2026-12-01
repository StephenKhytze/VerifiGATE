<?php

use App\Enums\Accounts\Permission;
use App\Models\User;
use App\Services\Accounts\PermissionResolver;
use Illuminate\Support\Facades\DB;

function resolverTestKeys(User $user): array
{
    return app(PermissionResolver::class)
        ->effective($user)
        ->map(fn (Permission $permission) => $permission->value)
        ->all();
}

it('gives an admin every permission by default', function () {
    $admin = User::factory()->admin()->create();

    expect(resolverTestKeys($admin))->toHaveCount(count(Permission::cases()));
});

it('gives faculty and guards exactly their configured defaults', function () {
    $faculty = User::factory()->faculty()->create();
    $guard = User::factory()->guard()->create();

    expect(resolverTestKeys($faculty))
        ->toEqualCanonicalizing(config('verifigate.accounts.role_defaults.faculty'))
        ->and(resolverTestKeys($guard))
        ->toEqualCanonicalizing(config('verifigate.accounts.role_defaults.guard'));
});

it('never gives faculty or guards account management by default', function () {
    foreach ([User::factory()->faculty()->create(), User::factory()->guard()->create()] as $user) {
        expect(resolverTestKeys($user))
            ->not->toContain('accounts.view')
            ->not->toContain('accounts.manage_permissions');
    }
});

it('lets a per-user difference grant a permission outside the role default', function () {
    $guard = User::factory()->guard()->create();
    DB::table('user_permissions')->insert([
        'user_id' => $guard->id, 'permission' => 'student_records.view', 'allowed' => true,
    ]);

    expect(resolverTestKeys($guard))->toContain('student_records.view');
});

it('lets a per-user difference revoke a permission inside the role default', function () {
    $guard = User::factory()->guard()->create();
    DB::table('user_permissions')->insert([
        'user_id' => $guard->id, 'permission' => 'gate.manual_entry', 'allowed' => false,
    ]);

    expect(resolverTestKeys($guard))
        ->not->toContain('gate.manual_entry')
        ->toContain('gate.guard_screen');
});

it('applies a role-level edit to every user of that role', function () {
    $first = User::factory()->guard()->create();
    $second = User::factory()->guard()->create();
    DB::table('role_permissions')->insert([
        'account_type' => 'guard', 'permission' => 'gate.turnstile', 'allowed' => false,
    ]);

    expect(resolverTestKeys($first))->not->toContain('gate.turnstile')
        ->and(resolverTestKeys($second))->not->toContain('gate.turnstile');
});

it('lets a per-user difference win over a role-level edit', function () {
    $guard = User::factory()->guard()->create();
    DB::table('role_permissions')->insert([
        'account_type' => 'guard', 'permission' => 'gate.turnstile', 'allowed' => false,
    ]);
    DB::table('user_permissions')->insert([
        'user_id' => $guard->id, 'permission' => 'gate.turnstile', 'allowed' => true,
    ]);

    expect(resolverTestKeys($guard))->toContain('gate.turnstile');
});

it('ignores permission keys that no longer exist', function () {
    $guard = User::factory()->guard()->create();
    DB::table('user_permissions')->insert([
        'user_id' => $guard->id, 'permission' => 'made.up', 'allowed' => true,
    ]);
    DB::table('role_permissions')->insert([
        'account_type' => 'guard', 'permission' => 'old.removed', 'allowed' => true,
    ]);

    expect(resolverTestKeys($guard))
        ->toEqualCanonicalizing(config('verifigate.accounts.role_defaults.guard'));
});

it('gives a deactivated account no permissions', function () {
    $active = User::factory()->admin()->create();
    $deactivated = User::factory()->admin()->deactivated()->create();

    expect($active->hasPermission(Permission::ViewAccounts))->toBeTrue()
        ->and($deactivated->hasPermission(Permission::ViewAccounts))->toBeFalse();
});
