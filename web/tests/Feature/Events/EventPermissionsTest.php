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

    $page = $this->actingAs($admin)->get('/events')->assertOk();
    expect($page->viewData('page')['props']['events'][0])->toHaveKey('paid_count');

    $this->actingAs($admin)->getJson('/events/feed')->assertOk();
    $this->actingAs($admin)->getJson('/events/overlaps?event_date=2026-12-20')->assertOk();
    $this->actingAs($admin)->get("/events/{$this->event->id}/letter")->assertOk();
    $this->actingAs($admin)->getJson("/events/{$this->event->id}/payments")->assertOk();
    $this->actingAs($admin)->postJson("/events/{$this->event->id}/payments", [
        'student_ids' => [$this->student->id],
        'is_paid' => true,
    ])->assertOk();
});

it('keeps faculty and guard off /events and both payment routes while preserving feed and letter view', function () {
    foreach ([User::factory()->faculty()->create(), User::factory()->guard()->create()] as $user) {
        $this->actingAs($user)->getJson('/events/feed')->assertOk();
        $this->actingAs($user)->get("/events/{$this->event->id}/letter")->assertOk();

        $this->actingAs($user)->get('/events')->assertForbidden();
        $this->actingAs($user)->getJson("/events/{$this->event->id}/payments")->assertForbidden();
        $this->actingAs($user)->postJson("/events/{$this->event->id}/payments", [
            'student_ids' => [$this->student->id],
            'is_paid' => true,
        ])->assertForbidden();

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
    }
});

it('allows a user with only events.mark_payment override to open /events and mark payments without managing events', function () {
    $staff = User::factory()->faculty()->create();
    DB::table('user_permissions')->insert([
        'user_id' => $staff->id,
        'permission' => 'events.mark_payment',
        'allowed' => true,
    ]);

    $this->actingAs($staff)->get('/events')->assertOk();
    $this->actingAs($staff)->getJson("/events/{$this->event->id}/payments")->assertOk();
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
    $this->actingAs($staff)->deleteJson("/events/{$this->event->id}")->assertForbidden();
});

it('omits payment data on /events when user has events.manage without events.mark_payment', function () {
    $manager = User::factory()->faculty()->create();
    DB::table('user_permissions')->insert([
        'user_id' => $manager->id,
        'permission' => 'events.manage',
        'allowed' => true,
    ]);

    $page = $this->actingAs($manager)->get('/events')->assertOk();
    expect($page->viewData('page')['props']['events'][0])->not->toHaveKey('paid_count');

    $this->actingAs($manager)->getJson("/events/{$this->event->id}/payments")->assertForbidden();
    $this->actingAs($manager)->postJson("/events/{$this->event->id}/payments", [
        'student_ids' => [$this->student->id],
        'is_paid' => true,
    ])->assertForbidden();
});

it('blocks feed and letter routes when events.view is revoked', function () {
    $faculty = User::factory()->faculty()->create();
    DB::table('user_permissions')->insert([
        'user_id' => $faculty->id,
        'permission' => 'events.view',
        'allowed' => false,
    ]);

    $this->actingAs($faculty)->getJson('/events/feed')->assertForbidden();
    $this->actingAs($faculty)->get("/events/{$this->event->id}/letter")->assertForbidden();
});
