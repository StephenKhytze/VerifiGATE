<?php

use App\Models\Guardian;
use App\Models\User;
use App\Models\VisitorAuditLog;
use App\Services\Pickup\GuardianManager;
use Database\Seeders\GateDemoSeeder;
use Illuminate\Database\Eloquent\Model;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['inertia.testing.ensure_pages_exist' => false]);   // the page file arrives with stage 7b
    $this->withoutVite();
    $this->seed(GateDemoSeeder::class);
});

function guardianPageElena(): Guardian
{
    return Guardian::where('first_name', 'ELENA')->firstOrFail();
}

function guardianPageData(array $override = []): array
{
    return $override + [
        'last_name' => 'TANTOCO',
        'first_name' => 'LORNA',
        'middle_name' => '',
        'suffix' => '',
        'mobile_number' => '',
        'external_ref' => '',
    ];
}

it('shows the guardians page to an admin with the full number', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/visitors')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('visitors/index')
        ->has('guardians.data', 1)
        ->where('guardians.data.0.name', guardianPageElena()->displayName())
        ->where('guardians.data.0.mobile_number', '09000000001')
        ->where('guardians.data.0.students', 1)
        ->where('guardians.data.0.is_active', true)
        ->where('guardians.meta.total', 1)
        ->where('filters.sort', 'name'));
});

it('shows a guard only the masked number', function () {
    $this->actingAs(User::factory()->guard()->create());

    $this->get('/visitors')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('visitors/index')
        ->missing('guardians.data.0.mobile_number')
        ->where('guardians.data.0.mobile_hint', fn ($hint) => is_string($hint) && str_contains($hint, '*')));
});

it('refuses an account without visitor access', function () {
    config(['verifigate.accounts.role_defaults.guard' => ['gate.guard_screen']]);
    $this->actingAs(User::factory()->guard()->create());

    $this->get('/visitors')->assertForbidden();
});

it('searches by name and filters by status', function () {
    Model::unguarded(fn () => Guardian::create(['last_name' => 'ZAMORA', 'first_name' => 'ANA', 'is_active' => false]));
    $this->actingAs(User::factory()->create());

    $this->get('/visitors?search=zamora')->assertInertia(fn (Assert $page) => $page
        ->where('guardians.meta.total', 1)->where('guardians.data.0.last_name', 'ZAMORA'));
    $this->get('/visitors?status=inactive')->assertInertia(fn (Assert $page) => $page
        ->where('guardians.meta.total', 1)->where('guardians.data.0.is_active', false));
    $this->get('/visitors?status=active')->assertInertia(fn (Assert $page) => $page
        ->where('guardians.meta.total', 1)->where('guardians.data.0.first_name', 'ELENA'));
});

it('does not search by mobile number', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/visitors?search=09000000001')->assertInertia(fn (Assert $page) => $page
        ->where('guardians.meta.total', 0));
});

it('adds a guardian with cleaned values and logs it', function () {
    $admin = User::factory()->create();

    $this->actingAs($admin)->post('/visitors', guardianPageData([
        'last_name' => ' dela cruz ',
        'first_name' => 'maria',
        'mobile_number' => '0917 123-4567',   // FAKE
    ]))->assertRedirect();

    $this->assertDatabaseHas('guardians', [
        'last_name' => 'DELA CRUZ',
        'first_name' => 'MARIA',
        'mobile_number' => '09171234567',
        'middle_name' => null,
        'external_ref' => null,
        'is_active' => true,
    ]);
    $this->assertDatabaseHas('visitor_audit_logs', ['action' => 'guardian_created', 'actor_id' => $admin->id]);
});

it('rejects a bad mobile number and missing names', function () {
    $this->actingAs(User::factory()->create());

    $this->post('/visitors', guardianPageData(['mobile_number' => '12345']))->assertSessionHasErrors('mobile_number');
    $this->post('/visitors', guardianPageData(['last_name' => '', 'first_name' => '']))
        ->assertSessionHasErrors(['last_name', 'first_name']);
});

it('rejects a duplicate external reference', function () {
    $this->actingAs(User::factory()->create());
    $this->post('/visitors', guardianPageData(['external_ref' => 'REF-1']))->assertRedirect();

    $this->post('/visitors', guardianPageData(['last_name' => 'ABAD', 'first_name' => 'ROSA', 'external_ref' => 'REF-1']))
        ->assertSessionHasErrors('external_ref');
});

it('blocks a guardian whose name is too close to an active one', function () {
    $this->actingAs(User::factory()->create());

    $this->post('/visitors', guardianPageData(['last_name' => 'de guzman', 'first_name' => 'elena']))
        ->assertSessionHasErrors('last_name');
    $this->post('/visitors', guardianPageData(['last_name' => 'DE GUZMANN', 'first_name' => 'ELENA']))
        ->assertSessionHasErrors('last_name');

    expect(Guardian::count())->toBe(1);
});

it('allows the same name once the other guardian is deactivated', function () {
    $admin = User::factory()->create();
    app(GuardianManager::class)->deactivate($admin, guardianPageElena());

    $this->actingAs($admin)->post('/visitors', guardianPageData(['last_name' => 'DE GUZMAN', 'first_name' => 'ELENA']))
        ->assertRedirect();

    expect(Guardian::count())->toBe(2);
});

it('edits a guardian without clashing with itself and logs the changed field', function () {
    $admin = User::factory()->create();
    $elena = guardianPageElena();

    $this->actingAs($admin)->put("/visitors/{$elena->id}", guardianPageData([
        'last_name' => $elena->last_name,
        'first_name' => $elena->first_name,
        'middle_name' => $elena->middle_name,
        'mobile_number' => '09000000009',   // FAKE
    ]))->assertRedirect();

    expect(Guardian::find($elena->id)->mobile_number)->toBe('09000000009');
    $log = VisitorAuditLog::where('action', 'guardian_updated')->firstOrFail();
    expect($log->details)->toBe(['fields' => ['mobile_number']]);
});

it('deactivates a guardian for an admin and refuses a guard', function () {
    $elena = guardianPageElena();

    $this->actingAs(User::factory()->guard()->create())
        ->post("/visitors/{$elena->id}/deactivate")->assertForbidden();
    expect($elena->fresh()->is_active)->toBeTrue();

    $this->actingAs(User::factory()->create())
        ->post("/visitors/{$elena->id}/deactivate")->assertRedirect();
    expect($elena->fresh()->is_active)->toBeFalse();
});

it('blocks reactivating a guardian whose name now clashes', function () {
    $admin = User::factory()->create();
    $elena = guardianPageElena();
    app(GuardianManager::class)->deactivate($admin, $elena);
    Model::unguarded(fn () => Guardian::create(['last_name' => $elena->last_name, 'first_name' => $elena->first_name]));

    $this->actingAs($admin)->post("/visitors/{$elena->id}/reactivate")->assertSessionHasErrors('guardian');

    expect($elena->fresh()->is_active)->toBeFalse();
});

it('reactivates a guardian with no clash', function () {
    $admin = User::factory()->create();
    $elena = guardianPageElena();
    app(GuardianManager::class)->deactivate($admin, $elena);

    $this->actingAs($admin)->post("/visitors/{$elena->id}/reactivate")->assertRedirect();

    expect($elena->fresh()->is_active)->toBeTrue();
});
