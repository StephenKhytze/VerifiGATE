<?php

use App\Models\User;

it('logs in with a username', function () {
    $user = User::factory()->create(['username' => 'Mixed.Case_1']);

    $this->post(route('login.store'), ['username' => 'Mixed.Case_1', 'password' => 'password'])
        ->assertRedirect(config('fortify.home'));

    $this->assertAuthenticatedAs($user);
});

it('matches the username in any letter case', function () {
    $user = User::factory()->create(['username' => 'Mixed.Case_1']);

    $this->post(route('login.store'), ['username' => 'mixed.case_1', 'password' => 'password']);

    $this->assertAuthenticatedAs($user);
});

it('logs in with an email address', function () {
    $user = User::factory()->create(['email' => 'someone@example.com']);

    $this->post(route('login.store'), ['username' => 'someone@example.com', 'password' => 'password']);

    $this->assertAuthenticatedAs($user);
});

it('logs in an account that has no email', function () {
    $user = User::factory()->create(['email' => null, 'username' => 'no.mail']);

    $this->post(route('login.store'), ['username' => 'no.mail', 'password' => 'password']);

    $this->assertAuthenticatedAs($user);
});

it('rejects a wrong password and an unknown username', function () {
    User::factory()->create(['username' => 'real.user']);

    $this->post(route('login.store'), ['username' => 'real.user', 'password' => 'wrong'])
        ->assertSessionHasErrors(['username' => trans('auth.failed')]);
    $this->assertGuest();

    $this->post(route('login.store'), ['username' => 'nobody', 'password' => 'password'])
        ->assertSessionHasErrors(['username' => trans('auth.failed')]);
    $this->assertGuest();
});

it('refuses a deactivated account with a clear message', function () {
    User::factory()->deactivated()->create(['username' => 'gone.user']);

    $this->post(route('login.store'), ['username' => 'gone.user', 'password' => 'password'])
        ->assertSessionHasErrors(['username' => 'This account has been deactivated.']);

    $this->assertGuest();
});

it('does not reveal a deactivated account to a wrong password', function () {
    User::factory()->deactivated()->create(['username' => 'gone.user']);

    $this->post(route('login.store'), ['username' => 'gone.user', 'password' => 'wrong'])
        ->assertSessionHasErrors(['username' => trans('auth.failed')]);
});

it('treats SQL-looking input as plain text', function () {
    User::factory()->create(['username' => 'real.user']);

    foreach ([
        "' OR '1'='1",
        "real.user' --",
        "x'; DROP TABLE users; --",
        'real.user%',
        '%',
    ] as $attempt) {
        $this->post(route('login.store'), ['username' => $attempt, 'password' => 'password'])
            ->assertSessionHasErrors(['username' => trans('auth.failed')]);

        $this->assertGuest();
    }

    expect(User::query()->count())->toBe(1);
});

it('refuses an over-long login without a server error', function () {
    $this->post(route('login.store'), [
        'username' => str_repeat('a', 300),
        'password' => 'password',
    ])->assertSessionHasErrors(['username' => trans('auth.failed')]);

    $this->assertGuest();
});
