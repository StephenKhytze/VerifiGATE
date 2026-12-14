<?php

use App\Enums\Accounts\Permission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();

    Route::middleware(['web', 'auth', 'can:accounts.view'])
        ->get('/_test/accounts-view', fn () => 'ok');

    Route::middleware(['web', 'auth'])
        ->get('/_test/any-user', fn () => 'ok');
});

it('defines a gate for every permission', function () {
    foreach (Permission::cases() as $permission) {
        expect(Gate::has($permission->value))->toBeTrue();
    }
});

it('answers can() from the effective permissions', function () {
    $admin = User::factory()->admin()->create();
    $guard = User::factory()->guard()->create();

    expect($admin->can('accounts.view'))->toBeTrue()
        ->and($guard->can('accounts.view'))->toBeFalse()
        ->and($guard->can('gate.guard_screen'))->toBeTrue();
});

it('lets a permission through and blocks the rest', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get('/_test/accounts-view')
        ->assertOk();

    $this->actingAs(User::factory()->guard()->create())
        ->get('/_test/accounts-view')
        ->assertForbidden();
});

it('sends guests to the login page', function () {
    $this->get('/_test/accounts-view')->assertRedirect(route('login'));
});

it('honours a per-user permission difference on a route', function () {
    $guard = User::factory()->guard()->create();
    DB::table('user_permissions')->insert([
        'user_id' => $guard->id, 'permission' => 'accounts.view', 'allowed' => true,
    ]);

    $this->actingAs($guard)->get('/_test/accounts-view')->assertOk();
});

it('keeps an active account signed in', function () {
    $this->actingAs(User::factory()->create())
        ->get('/_test/any-user')
        ->assertOk();
});

it('signs out a deactivated account on its next request', function () {
    $user = User::factory()->deactivated()->create();

    $this->actingAs($user)
        ->get('/_test/any-user')
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

it('answers a deactivated account with 401 on JSON requests', function () {
    $user = User::factory()->deactivated()->create();

    $this->actingAs($user)
        ->getJson('/_test/any-user')
        ->assertUnauthorized();
});

it('shares the effective permissions with the front end', function () {
    $guard = User::factory()->guard()->create();
    $expected = $guard->effectivePermissions()
        ->map(fn (Permission $permission) => $permission->value)
        ->values()
        ->all();

    $this->actingAs($guard)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('auth.permissions', $expected));
});

it('shares no permissions with guests', function () {
    $this->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('auth.permissions', []));
});
