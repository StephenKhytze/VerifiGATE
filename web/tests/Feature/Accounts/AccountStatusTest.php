<?php

use App\Models\AccountAuditLog;
use App\Models\User;
use App\Services\Accounts\AccountManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

function accountStatusProps(TestResponse $response): array
{
    $props = [];

    $response->assertInertia(function (Assert $page) use (&$props) {
        $props = $page->toArray()['props'];
    });

    return $props;
}

function accountStatusDelegate(string ...$keys): User
{
    $delegate = User::factory()->guard()->create();

    foreach ($keys as $key) {
        DB::table('user_permissions')->insert(['user_id' => $delegate->id, 'permission' => $key, 'allowed' => true]);
    }

    return $delegate;
}

function accountStatusSession(User $user): void
{
    DB::table('sessions')->insert([
        'id' => 'session-'.$user->id,
        'user_id' => $user->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'test',
        'payload' => 'x',
        'last_activity' => time(),
    ]);
}

function accountStatusPost(User $actor, string $route, User $target)
{
    return test()->actingAs($actor)->from(route('accounts.index'))->post(route($route, $target));
}

it('requires the right permission for each action', function () {
    $target = User::factory()->guard()->create();
    $viewOnly = accountStatusDelegate('accounts.view');

    accountStatusPost($viewOnly, 'accounts.deactivate', $target)->assertForbidden();
    accountStatusPost($viewOnly, 'accounts.reactivate', $target)->assertForbidden();
    accountStatusPost($viewOnly, 'accounts.password.reset', $target)->assertForbidden();
    accountStatusPost(User::factory()->faculty()->create(), 'accounts.deactivate', $target)->assertForbidden();

    expect($target->fresh()->isActive())->toBeTrue();
});

it('deactivates an account, ends its sessions and rotates its remember token', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->guard()->create();
    $oldToken = $target->remember_token;
    accountStatusSession($target);

    accountStatusPost($admin, 'accounts.deactivate', $target)->assertSessionHasNoErrors()->assertRedirect();

    $fresh = $target->fresh();

    expect($fresh->isActive())->toBeFalse()
        ->and($fresh->remember_token)->not->toBe($oldToken)
        ->and(DB::table('sessions')->where('user_id', $target->id)->count())->toBe(0)
        ->and(AccountAuditLog::query()->sole()->action->value)->toBe('account.deactivated');
});

it('does not log a second deactivation', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->guard()->create();

    accountStatusPost($admin, 'accounts.deactivate', $target);
    accountStatusPost($admin, 'accounts.deactivate', $target);

    expect(AccountAuditLog::query()->count())->toBe(1);
});

it('never lets an account deactivate itself', function () {
    $admin = User::factory()->admin()->create();

    accountStatusPost($admin, 'accounts.deactivate', $admin)->assertSessionHasErrors('account');

    expect($admin->fresh()->isActive())->toBeTrue();
});

it('only lets an admin deactivate, reactivate or reset an admin', function () {
    $delegate = accountStatusDelegate('accounts.view', 'accounts.edit', 'accounts.deactivate');
    $target = User::factory()->admin()->create();

    accountStatusPost($delegate, 'accounts.deactivate', $target)->assertForbidden();
    accountStatusPost($delegate, 'accounts.reactivate', $target)->assertForbidden();
    accountStatusPost($delegate, 'accounts.password.reset', $target)->assertForbidden();

    expect($target->fresh()->isActive())->toBeTrue();
});

it('refuses to deactivate or demote the last active admin', function () {
    $lastAdmin = User::factory()->admin()->create();
    $deactivatedAdmin = User::factory()->admin()->deactivated()->create();
    $manager = app(AccountManager::class);

    expect(fn () => $manager->deactivate($deactivatedAdmin, $lastAdmin))->toThrow(ValidationException::class)
        ->and($lastAdmin->fresh()->isActive())->toBeTrue();

    $guard = User::factory()->guard()->create();
    $owner = $guard->owner;

    $other = User::factory()->admin()->create();
    $manager->deactivate($lastAdmin, $other);

    expect($other->fresh()->isActive())->toBeFalse();
});

it('reactivates an account', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->guard()->deactivated()->create();

    accountStatusPost($admin, 'accounts.reactivate', $target)->assertSessionHasNoErrors();

    expect($target->fresh()->isActive())->toBeTrue()
        ->and(AccountAuditLog::query()->sole()->action->value)->toBe('account.reactivated');

    accountStatusPost($admin, 'accounts.reactivate', $target);

    expect(AccountAuditLog::query()->count())->toBe(1);
});

it('issues a new temporary password and returns it only in the response', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->guard()->create(['username' => 'forgetful']);
    $oldToken = $target->remember_token;
    accountStatusSession($target);

    $response = accountStatusPost($admin, 'accounts.password.reset', $target)->assertOk();
    $credentials = accountStatusProps($response)['credentials'];
    $fresh = $target->fresh();

    expect($credentials['username'])->toBe('forgetful')
        ->and($credentials['password'])->toMatch('/^[A-Za-z0-9]{4}(-[A-Za-z0-9]{4}){2}$/')
        ->and($fresh->must_change_password)->toBeTrue()
        ->and($fresh->remember_token)->not->toBe($oldToken)
        ->and(DB::table('sessions')->where('user_id', $target->id)->count())->toBe(0);

    $log = AccountAuditLog::query()->sole();

    expect($log->action->value)->toBe('account.temporary_password_issued')
        ->and($log->details)->toBeNull()
        ->and(json_encode($log->toArray()))->not->toContain($credentials['password']);
});

it('lets the user log in with the new password and not the old one', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->guard()->create(['username' => 'forgetful']);

    $response = accountStatusPost($admin, 'accounts.password.reset', $target);
    $password = accountStatusProps($response)['credentials']['password'];

    auth()->guard()->logout();
    $this->flushSession();

    $this->post(route('login.store'), ['username' => 'forgetful', 'password' => 'password'])
        ->assertSessionHasErrors('username');
    $this->assertGuest();

    $this->post(route('login.store'), ['username' => 'forgetful', 'password' => $password]);
    $this->assertAuthenticatedAs($target);
});

it('does not let an account reset its own password with the admin tool', function () {
    $admin = User::factory()->admin()->create();

    accountStatusPost($admin, 'accounts.password.reset', $admin)->assertSessionHasErrors('account');

    expect($admin->fresh()->must_change_password)->toBeFalse();
});

it('returns 404 for a non-numeric account id', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->post('/accounts/abc/deactivate')
        ->assertNotFound();
});
