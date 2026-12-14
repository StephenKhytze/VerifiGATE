<?php

use App\Models\User;
use Database\Seeders\GateDemoSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->withoutVite();

    config([
        'verifigate.station_token' => 't',
        'verifigate.ocr.url' => 'http://127.0.0.1:8001',
        'verifigate.ocr.token' => 'x',
        'verifigate.crop_url' => 'http://127.0.0.1:8003',
        'verifigate.uniform_mode' => 'unavailable',
    ]);
    $this->seed(GateDemoSeeder::class);
});

it('lets a guard use the guard screen endpoints and pages', function () {
    $guard = User::factory()->guard()->create();

    $this->actingAs($guard)->getJson('/gate/state')->assertOk();
    $this->actingAs($guard)->getJson('/gate/screen-state')->assertOk();
    $this->actingAs($guard)->getJson('/gate/people/search?q=guzman')->assertOk();
    $this->actingAs($guard)->get('/gate/guard')->assertOk();
    $this->actingAs($guard)->get('/gate/screen')->assertOk();
});

it('keeps other accounts off the guard screen endpoints and pages', function () {
    $faculty = User::factory()->faculty()->create();
    $eventId = $this->actingAs(User::factory()->admin()->create())
        ->postJson('/gate/events/manual')->json('event_id');

    foreach (['/gate/state', '/gate/screen-state', '/gate/people/search?q=guzman'] as $url) {
        $this->actingAs($faculty)->getJson($url)->assertForbidden();
    }

    $this->actingAs($faculty)->get('/gate/guard')->assertForbidden();
    $this->actingAs($faculty)->get('/gate/screen')->assertForbidden();
    $this->actingAs($faculty)->postJson('/gate/attendance-mode', ['status' => 'late'])->assertForbidden();
    $this->actingAs($faculty)
        ->postJson("/gate/events/{$eventId}/decision", ['decision' => 'approve'])
        ->assertForbidden();
});

it('lets a guard with manual entry start a manual entry', function () {
    $this->actingAs(User::factory()->guard()->create())
        ->postJson('/gate/events/manual')
        ->assertOk();
});

it('needs the manual entry permission to start or identify a manual entry', function () {
    $eventId = $this->actingAs(User::factory()->admin()->create())
        ->postJson('/gate/events/manual')->json('event_id');

    $guard = User::factory()->guard()->create();
    DB::table('user_permissions')->insert([
        'user_id' => $guard->id, 'permission' => 'gate.manual_entry', 'allowed' => false,
    ]);

    $this->actingAs($guard)->postJson('/gate/events/manual')->assertForbidden();
    $this->actingAs($guard)
        ->postJson("/gate/events/{$eventId}/identify", ['person_type' => 'student', 'person_id' => 1])
        ->assertForbidden();
    $this->actingAs($guard)->getJson('/gate/state')->assertOk();
});
