<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('an admin is sent to the admin dashboard', function () {
    $this->actingAs(User::factory()->admin()->create());

    $this->get(route('dashboard'))->assertRedirect('/dashboard/admin');
});

test('a faculty account is sent to the faculty dashboard', function () {
    $this->actingAs(User::factory()->faculty()->create());

    $this->get(route('dashboard'))->assertRedirect('/dashboard/faculty');
});

test('a guard is sent to the guard screen', function () {
    $this->actingAs(User::factory()->guard()->create());

    $this->get(route('dashboard'))->assertRedirect(route('gate.guard'));
});

test('an account without a dashboard permission falls back to accounts, then a 403', function () {
    $faculty = User::factory()->faculty()->create();
    DB::table('user_permissions')->insert([
        'user_id' => $faculty->id, 'permission' => 'reports.faculty_dashboard', 'allowed' => false,
    ]);

    $this->actingAs($faculty)->get(route('dashboard'))->assertForbidden();

    DB::table('user_permissions')->insert([
        'user_id' => $faculty->id, 'permission' => 'accounts.view', 'allowed' => true,
    ]);

    $this->get(route('dashboard'))->assertRedirect(route('accounts.index'));
});
