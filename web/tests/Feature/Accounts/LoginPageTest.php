<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

it('renders the login page without a reset-link prop', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/login')
            ->missing('canResetPassword'));
});

it('passes a status message to the login page', function () {
    $this->withSession(['status' => 'Hello there'])
        ->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page->where('status', 'Hello there'));
});

it('shows the deactivated message after an active session is ended', function () {
    $user = User::factory()->deactivated()->create();

    $this->actingAs($user)
        ->followingRedirects()
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/login')
            ->where('errors.username', 'This account has been deactivated.'));
});
