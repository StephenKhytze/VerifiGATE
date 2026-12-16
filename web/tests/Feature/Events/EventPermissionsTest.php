<?php

use App\Enums\Events\EventType;
use App\Models\Event;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\GateDemoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    $this->seed(GateDemoSeeder::class);

    $sy = SchoolYear::where('is_current', true)->firstOrFail();
    Storage::disk('local')->put('event-letters/sample.pdf', 'pdf-bytes');

    $this->event = Event::create([
        'school_year_id' => $sy->id,
        'name' => 'Permission Test Event',
        'event_type' => EventType::Major,
        'event_date' => '2026-12-20',
        'requires_ticket' => true,
        'requires_uniform_check' => false,
        'letter_path' => 'event-letters/sample.pdf',
        'letter_name' => 'sample.pdf',
    ]);
    $this->student = Student::firstOrFail();
});

it('requires authentication for all event endpoints', function () {
    $this->get('/events')->assertRedirect();
    $this->getJson('/events/feed')->assertUnauthorized();
    $this->getJson('/events/overlaps?event_date=2026-12-20')->assertUnauthorized();
    $this->postJson('/events', [])->assertUnauthorized();
    $this->getJson("/events/{$this->event->id}/letter")->assertUnauthorized();
    $this->getJson("/events/{$this->event->id}/payments")->assertUnauthorized();
    $this->postJson("/events/{$this->event->id}/payments", [])->assertUnauthorized();
});

it('allows admin full access to event management and payment marking', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get('/events')->assertOk();
    $this->actingAs($admin)->getJson('/events/feed')->assertOk();
    $this->actingAs($admin)->getJson('/events/overlaps?event_date=2026-12-20')->assertOk();
    $this->actingAs($admin)->get("/events/{$this->event->id}/letter")->assertOk();
    $this->actingAs($admin)->getJson("/events/{$this->event->id}/payments")->assertOk();
    $this->actingAs($admin)->postJson("/events/{$this->event->id}/payments", [
        'student_ids' => [$this->student->id],
        'is_paid' => true,
    ])->assertOk();
});

it('allows faculty and guard to view events but blocks managing and payment marking by default', function () {
    foreach ([User::factory()->faculty()->create(), User::factory()->guard()->create()] as $user) {
        $this->actingAs($user)->get('/events')->assertOk();
        $this->actingAs($user)->getJson('/events/feed')->assertOk();
        $this->actingAs($user)->get("/events/{$this->event->id}/letter")->assertOk();
        $this->actingAs($user)->getJson("/events/{$this->event->id}/payments")->assertOk();

        $this->actingAs($user)->getJson('/events/overlaps?event_date=2026-12-20')->assertForbidden();
        $this->actingAs($user)->postJson('/events', [
            'name' => 'Unauthorized',
            'event_type' => 'major',
            'event_date' => '2026-12-21',
            'requires_ticket' => false,
            'requires_uniform_check' => false,
        ])->assertForbidden();
        $this->actingAs($user)->putJson("/events/{$this->event->id}", [
            'name' => 'Unauthorized Edit',
            'event_type' => 'major',
            'event_date' => '2026-12-20',
            'requires_ticket' => true,
            'requires_uniform_check' => false,
        ])->assertForbidden();
        $this->actingAs($user)->postJson("/events/{$this->event->id}/cancel")->assertForbidden();
        $this->actingAs($user)->deleteJson("/events/{$this->event->id}")->assertForbidden();
        $this->actingAs($user)->postJson("/events/{$this->event->id}/payments", [
            'student_ids' => [$this->student->id],
            'is_paid' => true,
        ])->assertForbidden();
    }
});

it('allows a designated user with events.mark_payment override to mark payments without events.manage', function () {
    $staff = User::factory()->faculty()->create();
    DB::table('user_permissions')->insert([
        'user_id' => $staff->id,
        'permission' => 'events.mark_payment',
        'allowed' => true,
    ]);

    $this->actingAs($staff)->postJson("/events/{$this->event->id}/payments", [
        'student_ids' => [$this->student->id],
        'is_paid' => true,
    ])->assertOk();

    $this->actingAs($staff)->postJson('/events', [
        'name' => 'Still Forbidden',
        'event_type' => 'major',
        'event_date' => '2026-12-22',
        'requires_ticket' => false,
        'requires_uniform_check' => false,
    ])->assertForbidden();
});

it('blocks viewing events, letters, feed, and payments when events.view is revoked', function () {
    $faculty = User::factory()->faculty()->create();
    DB::table('user_permissions')->insert([
        'user_id' => $faculty->id,
        'permission' => 'events.view',
        'allowed' => false,
    ]);

    $this->actingAs($faculty)->get('/events')->assertForbidden();
    $this->actingAs($faculty)->getJson('/events/feed')->assertForbidden();
    $this->actingAs($faculty)->get("/events/{$this->event->id}/letter")->assertForbidden();
    $this->actingAs($faculty)->getJson("/events/{$this->event->id}/payments")->assertForbidden();
});
