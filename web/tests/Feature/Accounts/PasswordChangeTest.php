<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

it('sends a user with a temporary password to the change page', function () {
    $user = User::factory()->mustChangePassword()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(route('password.change'));
});

it('does not redirect a user without a temporary password', function () {
    $response = $this->actingAs(User::factory()->create())->get(route('dashboard'));

    expect($response->headers->get('Location'))->not->toBe(route('password.change'));
});

it('answers JSON requests with 403 until the password is changed', function () {
    $user = User::factory()->mustChangePassword()->create();

    $this->actingAs($user)->getJson(route('dashboard'))->assertForbidden();
});

it('shows the change page', function () {
    $user = User::factory()->mustChangePassword()->create();

    $this->actingAs($user)
        ->get(route('password.change'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/change-password'));
});

it('saves the new password and clears the flag', function () {
    $user = User::factory()->mustChangePassword()->create();

    $this->actingAs($user)
        ->put(route('password.change.update'), [
            'password' => 'a-brand-new-password',
            'password_confirmation' => 'a-brand-new-password',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(config('fortify.home'));

    $user->refresh();

    expect($user->must_change_password)->toBeFalse()
        ->and(Hash::check('a-brand-new-password', $user->password))->toBeTrue();
});

it('rejects reusing the temporary password', function () {
    $user = User::factory()->mustChangePassword()->create();

    $this->actingAs($user)
        ->put(route('password.change.update'), [
            'password' => 'password',
            'password_confirmation' => 'password',
        ])
        ->assertSessionHasErrors('password');

    expect($user->fresh()->must_change_password)->toBeTrue();
});

it('rejects a mismatched confirmation', function () {
    $user = User::factory()->mustChangePassword()->create();

    $this->actingAs($user)
        ->put(route('password.change.update'), [
            'password' => 'a-brand-new-password',
            'password_confirmation' => 'something-else-entirely',
        ])
        ->assertSessionHasErrors('password');

    expect($user->fresh()->must_change_password)->toBeTrue();
});

it('still lets a user with a temporary password log out', function () {
    $user = User::factory()->mustChangePassword()->create();

    $this->actingAs($user)->post(route('logout'));

    $this->assertGuest();
});

it('keeps the change routes away from guests', function () {
    $this->get(route('password.change'))->assertRedirect(route('login'));
    $this->put(route('password.change.update'), [])->assertRedirect(route('login'));
});
