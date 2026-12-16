<?php

use App\Enums\Events\EventType;
use App\Enums\Gate\Direction;
use App\Enums\Gate\GateStatus;
use App\Enums\Gate\PersonType;
use App\Enums\Gate\VerificationMethod;
use App\Models\Event;
use App\Models\Exemption;
use App\Models\ExemptionType;
use App\Models\GateEvent;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use App\Services\Reports\PlaceholderPanels;
use Carbon\CarbonImmutable;
use Database\Seeders\GateDemoSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    config([
        'app.timezone' => 'UTC',
        'verifigate.reports.timezone' => 'Asia/Manila',
    ]);
    $this->seed(GateDemoSeeder::class);
});

afterEach(function () {
    CarbonImmutable::setTestNow();
});

it('feeds Event Status and Uniform Exceptions dashboard cards from real active events and exemptions', function () {
    $nowManila = CarbonImmutable::parse('2026-12-14 14:00:00', 'Asia/Manila');
    CarbonImmutable::setTestNow($nowManila->utc());

    $sy = SchoolYear::where('is_current', true)->firstOrFail();
    $deptShirt = ExemptionType::where('name', 'Department Shirt')->firstOrFail();
    $civilian = ExemptionType::where('name', 'Civilian')->firstOrFail();
    $student = Student::where('student_number', 'C24-9001')->firstOrFail();
    $otherStudent = Student::where('student_number', 'H24-0137')->firstOrFail();

    $event = Event::create([
        'school_year_id' => $sy->id,
        'name' => 'Campus Fiesta',
        'event_type' => EventType::Major,
        'event_date' => '2026-12-14',
        'start_time' => '10:00:00',
        'end_time' => '18:00:00',
        'requires_ticket' => false,
        'requires_uniform_check' => true,
        'capacity' => 450,
    ]);
    $event->exemptionTypes()->sync([$deptShirt->id]);

    GateEvent::create([
        'school_year_id' => $sy->id,
        'direction' => Direction::In,
        'person_type' => PersonType::Student,
        'student_id' => $student->id,
        'status' => GateStatus::Approved,
        'verification_method' => VerificationMethod::OcrAuto,
        'event_id' => $event->id,
        'scanned_at' => $nowManila->subHour()->utc(),
    ]);

    Exemption::create([
        'student_id' => $otherStudent->id,
        'exemption_type_id' => $civilian->id,
        'date' => '2026-12-14',
    ]);

    $panels = app(PlaceholderPanels::class);
    $status = $panels->eventStatus();
    $exceptions = $panels->uniformExceptions();

    expect($status)->toMatchArray([
        'active' => true,
        'name' => 'Campus Fiesta',
        'date' => 'December 14, 2026',
        'attendees' => 1,
        'capacity' => 450,
    ]);

    expect($exceptions)->toHaveCount(2)
        ->and($exceptions[0])->toMatchArray([
            'label' => 'Campus Fiesta',
            'exceptions' => [['name' => 'Department Shirt', 'info' => true]],
        ])
        ->and($exceptions[1]['exceptions'][0])->toMatchArray([
            'name' => 'Civilian',
            'info' => false,
        ]);

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->get('/dashboard/admin')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('dashboard.event.active', true)
            ->where('dashboard.event.name', 'Campus Fiesta')
            ->where('dashboard.event.attendees', 1)
            ->has('dashboard.exceptions.rows', 2));
});
