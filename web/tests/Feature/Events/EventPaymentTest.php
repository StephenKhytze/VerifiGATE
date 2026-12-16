<?php

use App\Enums\Events\EventType;
use App\Models\Event;
use App\Models\EventPayment;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\GateDemoSeeder;

beforeEach(function () {
    $this->seed(GateDemoSeeder::class);
    $this->admin = User::factory()->admin()->create();
    $sy = SchoolYear::where('is_current', true)->firstOrFail();

    $this->event = Event::create([
        'school_year_id' => $sy->id,
        'name' => 'Ticketed Concert',
        'event_type' => EventType::Major,
        'event_date' => '2026-12-20',
        'requires_ticket' => true,
        'requires_uniform_check' => false,
    ]);
});

it('shows students without payment rows as unpaid and supports search, filters, and pagination', function () {
    $firstPage = $this->actingAs($this->admin)
        ->getJson("/events/{$this->event->id}/payments?per_page=5&page=1")
        ->assertOk()
        ->assertJsonPath('pagination.per_page', 5)
        ->assertJsonPath('pagination.current_page', 1)
        ->assertJsonPath('summary.paid', 0);

    expect($firstPage->json('rows'))->toHaveCount(5)
        ->and($firstPage->json('rows.0.is_paid'))->toBeFalse()
        ->and($firstPage->json('rows.0.marked_by'))->toBeNull();

    // Search by student number
    $this->actingAs($this->admin)
        ->getJson("/events/{$this->event->id}/payments?search=H24-0137")
        ->assertOk()
        ->assertJsonCount(1, 'rows')
        ->assertJsonPath('rows.0.student_number', 'H24-0137')
        ->assertJsonPath('rows.0.is_paid', false);
});

it('supports individual and bulk marking of paid and unpaid statuses with audit actor and timestamp', function () {
    $students = Student::orderBy('id')->take(3)->get();
    $ids = $students->pluck('id')->all();

    // Bulk mark 3 students paid
    $this->actingAs($this->admin)
        ->postJson("/events/{$this->event->id}/payments", [
            'student_ids' => $ids,
            'is_paid' => true,
        ])
        ->assertOk()
        ->assertJsonPath('summary.paid', 3);

    foreach ($ids as $id) {
        $row = EventPayment::where('event_id', $this->event->id)
            ->where('student_id', $id)
            ->firstOrFail();
        expect($row->is_paid)->toBeTrue()
            ->and($row->marked_by)->toBe($this->admin->id)
            ->and($row->marked_at)->not->toBeNull();
    }

    // Individual mark 1 student unpaid
    $this->actingAs($this->admin)
        ->postJson("/events/{$this->event->id}/payments?status=paid", [
            'student_ids' => [$ids[0]],
            'is_paid' => false,
        ])
        ->assertOk()
        ->assertJsonPath('summary.paid', 2)
        ->assertJsonCount(2, 'rows');

    expect(
        EventPayment::where('event_id', $this->event->id)
            ->where('student_id', $ids[0])
            ->firstOrFail()
            ->is_paid,
    )->toBeFalse();
});
