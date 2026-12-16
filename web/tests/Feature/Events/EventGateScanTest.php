<?php

use App\Enums\Events\EventType;
use App\Enums\Gate\AttendanceStatus;
use App\Enums\Gate\FlagReason;
use App\Enums\Gate\GateStatus;
use App\Enums\Gate\UniformStatus;
use App\Models\Event;
use App\Models\EventPayment;
use App\Models\ExemptionType;
use App\Models\GateEvent;
use App\Models\SchoolYear;
use App\Models\SmsNotification;
use App\Models\Student;
use App\Models\User;
use App\Services\IdScan\EventContext;
use App\Services\IdScan\Identity;
use App\Services\IdScan\ScanRouter;
use App\Services\IdScan\UniformProvider;
use App\Services\IdScan\UniformResult;
use App\Services\Reports\AbsenceProvider;
use App\Services\Reports\AttendanceReport;
use App\Services\Reports\ReportPeriod;
use App\Enums\Reports\Period;
use Carbon\CarbonImmutable;
use Database\Seeders\GateDemoSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'verifigate.station_token' => 't',
        'verifigate.ocr.url' => 'http://127.0.0.1:8001',
        'verifigate.ocr.token' => 'x',
        'verifigate.crop_url' => 'http://127.0.0.1:8003',
        'verifigate.uniform_mode' => 'stub_compliant',
        'verifigate.notifications.driver' => 'mock',
        'app.timezone' => 'UTC',
        'verifigate.reports.timezone' => 'Asia/Manila',
    ]);
    Cache::forget('gate.attendance_status');
    $this->seed(GateDemoSeeder::class);
    $this->guardUser = User::factory()->guard()->create();
});

afterEach(function () {
    CarbonImmutable::setTestNow();
});

function fakeStudentOcr(string $studentNumber = 'H24-0137', string $name = 'JUAN MIGUEL C. DE GUZMAN'): void
{
    $box = [[0, 0], [9, 0], [9, 9], [0, 9]];
    Http::clearResolvedInstances();
    Http::fake([
        '*/ocr' => Http::response([
            'lines' => [
                ['text' => 'LAGUNA COLLEGE', 'confidence' => 0.99, 'box' => $box],
                ['text' => $name, 'confidence' => 0.97, 'box' => $box],
                ['text' => "Student No.: {$studentNumber}", 'confidence' => 0.96, 'box' => $box],
            ],
            'mean_confidence' => 0.97,
            'type_hint' => 'lc_card',
        ]),
        '*/crops/*' => Http::response('JPEGBYTES', 200),
    ]);
}

function fakeVisitorOcr(string $name = 'MARIA ELENA SANTOS'): void
{
    $box = [[0, 0], [9, 0], [9, 9], [0, 9]];
    Http::clearResolvedInstances();
    Http::fake([
        '*/ocr' => Http::response([
            'lines' => [
                ['text' => 'REPUBLIKA NG PILIPINAS', 'confidence' => 0.99, 'box' => $box],
                ['text' => $name, 'confidence' => 0.97, 'box' => $box],
            ],
            'mean_confidence' => 0.98,
            'type_hint' => 'national_id',
        ]),
        '*/crops/*' => Http::response('JPEGBYTES', 200),
    ]);
}

function postGateScan($test)
{
    return $test->call(
        'POST',
        '/api/station/scans',
        [],
        [],
        [],
        ['HTTP_X_STATION_TOKEN' => 't', 'CONTENT_TYPE' => 'image/jpeg'],
        'jpeg-bytes',
    );
}

it('routes ticketed event scans based on explicit paid status vs missing or unpaid rows', function () {
    $nowManila = CarbonImmutable::parse('2026-12-14 14:00:00', 'Asia/Manila');
    CarbonImmutable::setTestNow($nowManila->utc());

    $sy = SchoolYear::where('is_current', true)->firstOrFail();
    $paidStudent = Student::where('student_number', 'H24-0137')->firstOrFail();
    $unpaidRowStudent = Student::where('student_number', 'H24-9001')->firstOrFail();
    $missingRowStudent = Student::where('student_number', 'H24-9002')->firstOrFail();

    $event = Event::create([
        'school_year_id' => $sy->id,
        'name' => 'Battle of the Bands',
        'event_type' => EventType::Major,
        'event_date' => '2026-12-14',
        'start_time' => '13:00:00',
        'end_time' => '18:00:00',
        'requires_ticket' => true,
        'requires_uniform_check' => false,
    ]);

    EventPayment::create(['event_id' => $event->id, 'student_id' => $paidStudent->id, 'is_paid' => true]);
    EventPayment::create(['event_id' => $event->id, 'student_id' => $unpaidRowStudent->id, 'is_paid' => false]);
    // $missingRowStudent intentionally has no row in event_payments

    $box = [[0, 0], [9, 0], [9, 9], [0, 9]];
    $ocrPayload = fn (string $num, string $name) => [
        'lines' => [
            ['text' => 'LAGUNA COLLEGE', 'confidence' => 0.99, 'box' => $box],
            ['text' => $name, 'confidence' => 0.97, 'box' => $box],
            ['text' => "Student No.: {$num}", 'confidence' => 0.96, 'box' => $box],
        ],
        'mean_confidence' => 0.97,
        'type_hint' => 'lc_card',
    ];
    Http::fake([
        '*/ocr' => Http::sequence()
            ->push($ocrPayload('H24-0137', 'JUAN MIGUEL C. DE GUZMAN'))
            ->push($ocrPayload('H24-9001', 'JUAN B. DEL MUNDO'))
            ->push($ocrPayload('H24-9002', 'MARIA ALBA A. DE LOS SANTOS')),
        '*/crops/*' => Http::response('JPEGBYTES', 200),
    ]);

    // Paid student auto-approved
    $paidRes = postGateScan($this)->assertOk()->assertJsonPath('result', 'approved');
    $paidGateEvent = GateEvent::findOrFail($paidRes->json('event_id'));
    expect($paidGateEvent->event_id)->toBe($event->id)
        ->and($paidGateEvent->attendance_status)->toBeNull();

    // Explicit unpaid row flagged for guard with EventUnpaid
    $unpaidRes = postGateScan($this)->assertOk()->assertJsonPath('result', 'pending');
    $unpaidId = $unpaidRes->json('event_id');
    expect(GateEvent::findOrFail($unpaidId)->flags->pluck('reason')->all())
        ->toContain(FlagReason::EventUnpaid);

    // Missing payment row also treated as unpaid
    $missingRes = postGateScan($this)->assertOk()->assertJsonPath('result', 'pending');
    $missingId = $missingRes->json('event_id');
    expect(GateEvent::findOrFail($missingId)->flags->pluck('reason')->all())
        ->toContain(FlagReason::EventUnpaid);

    // Guard can still manually approve or deny an unpaid student
    $this->actingAs($this->guardUser)
        ->postJson("/gate/events/{$unpaidId}/decision", ['decision' => 'deny'])
        ->assertOk()
        ->assertJsonPath('status', 'flagged');
});

it('skips the uniform provider entirely when the active event does not require a uniform check', function () {
    $nowManila = CarbonImmutable::parse('2026-12-14 14:00:00', 'Asia/Manila');
    CarbonImmutable::setTestNow($nowManila->utc());

    $sy = SchoolYear::where('is_current', true)->firstOrFail();
    $student = Student::where('student_number', 'H24-0137')->firstOrFail();
    $event = Event::create([
        'school_year_id' => $sy->id,
        'name' => 'No-Uniform Concert',
        'event_type' => EventType::Major,
        'event_date' => '2026-12-14',
        'requires_ticket' => true,
        'requires_uniform_check' => false,
    ]);
    EventPayment::create(['event_id' => $event->id, 'student_id' => $student->id, 'is_paid' => true]);

    $spyUniform = new class implements UniformProvider {
        public int $calls = 0;

        public function current(?Student $student = null): UniformResult
        {
            $this->calls++;

            return new UniformResult(UniformStatus::NonCompliant, 95.0);
        }
    };
    $this->app->instance(UniformProvider::class, $spyUniform);

    fakeStudentOcr('H24-0137', 'JUAN MIGUEL C. DE GUZMAN');
    $res = postGateScan($this)->assertOk()->assertJsonPath('result', 'approved');
    $gateEvent = GateEvent::findOrFail($res->json('event_id'));

    expect($spyUniform->calls)->toBe(0)
        ->and($gateEvent->uniform_status)->toBeNull()
        ->and($gateEvent->uniform_confidence)->toBeNull()
        ->and($gateEvent->flags)->toBeEmpty();
});

it('applies event-wide uniform exemptions in pure ScanRouter without creating exemptions rows', function () {
    $student = Student::where('student_number', 'H24-0137')->firstOrFail();
    $identity = new Identity(
        type: \App\Enums\Gate\PersonType::Student,
        model: $student,
        active: true,
        nameScore: 99.0,
        ocrConfidence: 98.0,
    );

    $router = new ScanRouter;
    $ctx = new EventContext(
        id: 1,
        name: 'BSN Capping',
        requiresTicket: false,
        requiresUniformCheck: true,
        isPaid: true,
        allowedExemptionNames: ['Department Shirt'],
    );

    $allowed = $router->route($identity, new UniformResult(UniformStatus::NonCompliant, 90.0, 'Department Shirt'), false, collect(), $ctx);
    $denied = $router->route($identity, new UniformResult(UniformStatus::NonCompliant, 90.0, 'P.E. Uniform'), false, collect(), $ctx);

    expect($allowed->status)->toBe(GateStatus::Approved)
        ->and($allowed->flags)->toBe([])
        ->and($denied->status)->toBe(GateStatus::Pending)
        ->and($denied->flags)->toBe([FlagReason::UniformNonCompliant]);
});

it('routes visitors through the event with no uniform check, no ticket check, and no SMS', function () {
    $nowManila = CarbonImmutable::parse('2026-12-14 14:00:00', 'Asia/Manila');
    CarbonImmutable::setTestNow($nowManila->utc());

    $sy = SchoolYear::where('is_current', true)->firstOrFail();
    $event = Event::create([
        'school_year_id' => $sy->id,
        'name' => 'Ticketed Gala',
        'event_type' => EventType::Major,
        'event_date' => '2026-12-14',
        'requires_ticket' => true,
        'requires_uniform_check' => true,
    ]);

    fakeVisitorOcr('NON LC VISITOR');
    $res = postGateScan($this)->assertOk()->assertJsonPath('result', 'pending');
    $gateEvent = GateEvent::findOrFail($res->json('event_id'));

    expect($gateEvent->event_id)->toBe($event->id)
        ->and($gateEvent->attendance_status)->toBeNull()
        ->and($gateEvent->uniform_status)->toBeNull()
        ->and($gateEvent->flags->pluck('reason')->all())->toBe([FlagReason::VisitorReview]);

    $this->actingAs($this->guardUser)
        ->postJson("/gate/events/{$gateEvent->id}/decision", ['decision' => 'approve'])
        ->assertOk()
        ->assertJsonPath('status', 'approved');

    expect(SmsNotification::where('gate_event_id', $gateEvent->id)->count())->toBe(0);
});

it('keeps class attendance accurate: event-only day is present not late/absent, and outside-window scans stamp normally', function () {
    $sy = SchoolYear::where('is_current', true)->firstOrFail();
    $student = Student::where('student_number', 'H24-0137')->firstOrFail();
    $studentTwo = Student::where('student_number', 'H24-9001')->firstOrFail();

    // Monday 2026-12-14 (regular JHS school day): event runs 13:00-17:00 Manila
    $event = Event::create([
        'school_year_id' => $sy->id,
        'name' => 'Afternoon Event',
        'event_type' => EventType::Major,
        'event_date' => '2026-12-14',
        'start_time' => '13:00:00',
        'end_time' => '17:00:00',
        'requires_ticket' => false,
        'requires_uniform_check' => false,
    ]);

    // Guard sets toggle to Late OUTSIDE event window (12:30 Manila) -> allowed
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-14 12:30:00', 'Asia/Manila')->utc());
    $this->actingAs($this->guardUser)
        ->postJson('/gate/attendance-mode', ['status' => 'late'])
        ->assertOk();

    // Inside window (13:00:00 exact start): toggle disabled, scan does not take Late stamp
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-14 13:00:00', 'Asia/Manila')->utc());
    $this->actingAs($this->guardUser)->getJson('/gate/state')
        ->assertOk()
        ->assertJsonPath('attendance.toggle', false)
        ->assertJsonPath('event.name', 'Afternoon Event');
    $this->actingAs($this->guardUser)
        ->postJson('/gate/attendance-mode', ['status' => 'on_time'])
        ->assertStatus(409);

    fakeStudentOcr('H24-0137', 'JUAN MIGUEL C. DE GUZMAN');
    $eventScanId = postGateScan($this)->assertOk()->assertJsonPath('result', 'approved')->json('event_id');
    $eventScan = GateEvent::findOrFail($eventScanId);
    expect($eventScan->event_id)->toBe($event->id)
        ->and($eventScan->attendance_status)->toBeNull();

    // AttendanceReport counts this student as present (NOT late, NOT absent)
    $this->app->instance(AbsenceProvider::class, new class implements AbsenceProvider {
        public function forStudents(array $studentIds, ReportPeriod $period): array
        {
            return array_fill_keys($studentIds, 0);
        }
    });
    $report = $this->app->make(AttendanceReport::class);
    $period = ReportPeriod::for(Period::Daily, CarbonImmutable::parse('2026-12-14 14:00:00', 'Asia/Manila'));
    $rows = $report->rowsFor([$student->id], $period);
    expect($rows[0]['present'])->toBe(1)
        ->and($rows[0]['late'])->toBe(0);

    // SchoolLogsController stays consistent: event scan is marked present, not late
    $admin = User::factory()->admin()->create();
    $logsRes = $this->actingAs($admin)->get('/logs?period=daily&date=2026-12-14');
    $logsRes->assertOk();
    $logRow = collect($logsRes->viewData('page')['props']['logs']['data'])
        ->firstWhere('code', 'H24-0137');
    expect($logRow['attendance_status'])->toBe('present');

    // After window ends (17:00:01 Manila): toggle re-enabled and normal Late stamp applies
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-14 17:00:01', 'Asia/Manila')->utc());
    $this->actingAs($this->guardUser)->getJson('/gate/state')
        ->assertOk()
        ->assertJsonPath('attendance.toggle', true)
        ->assertJsonPath('event', null);

    fakeStudentOcr('H24-9001', 'JUAN B. DEL MUNDO');
    $regularId = postGateScan($this)->assertOk()->json('event_id');
    $regularScan = GateEvent::findOrFail($regularId);
    expect($regularScan->event_id)->toBeNull()
        ->and($regularScan->attendance_status)->toBe(AttendanceStatus::Late);
});

it('shows event banner and unpaid reason on guard screen while hiding flag reasons from student screen', function () {
    $nowManila = CarbonImmutable::parse('2026-12-14 14:00:00', 'Asia/Manila');
    CarbonImmutable::setTestNow($nowManila->utc());

    $sy = SchoolYear::where('is_current', true)->firstOrFail();
    Event::create([
        'school_year_id' => $sy->id,
        'name' => 'Battle of the Bands',
        'event_type' => EventType::Major,
        'event_date' => '2026-12-14',
        'requires_ticket' => true,
        'requires_uniform_check' => false,
    ]);

    fakeStudentOcr('H24-0137', 'JUAN MIGUEL C. DE GUZMAN');
    postGateScan($this)->assertOk()->assertJsonPath('result', 'pending');

    $this->actingAs($this->guardUser)->getJson('/gate/state')
        ->assertOk()
        ->assertJsonPath('event.name', 'Battle of the Bands')
        ->assertJsonPath('event.requires_ticket', true)
        ->assertJsonPath('event.requires_uniform_check', false)
        ->assertJsonFragment(['code' => 'event_unpaid', 'label' => 'Event ticket not marked paid']);

    $screenRes = $this->actingAs($this->guardUser)->getJson('/gate/screen-state')
        ->assertOk()
        ->assertJsonPath('screen', 'scanning')
        ->assertJsonPath('event.name', 'Battle of the Bands');

    expect($screenRes->json())->not->toHaveKey('flags')
        ->and(json_encode($screenRes->json()))->not->toContain('event_unpaid')
        ->and(json_encode($screenRes->json()))->not->toContain('not marked paid');
});

it('applies event rules to manual entry and identify flow', function () {
    $nowManila = CarbonImmutable::parse('2026-12-14 14:00:00', 'Asia/Manila');
    CarbonImmutable::setTestNow($nowManila->utc());

    $sy = SchoolYear::where('is_current', true)->firstOrFail();
    $student = Student::where('student_number', 'H24-0137')->firstOrFail();
    $event = Event::create([
        'school_year_id' => $sy->id,
        'name' => 'Ticketed Manual Test',
        'event_type' => EventType::Major,
        'event_date' => '2026-12-14',
        'requires_ticket' => true,
        'requires_uniform_check' => false,
    ]);

    $gateEventId = $this->actingAs($this->guardUser)->postJson('/gate/events/manual')
        ->assertOk()->json('event_id');

    $this->actingAs($this->guardUser)
        ->postJson("/gate/events/{$gateEventId}/identify", [
            'person_type' => 'student',
            'person_id' => $student->id,
        ])
        ->assertOk()
        ->assertJsonFragment(['code' => 'event_unpaid']);

    $gateEvent = GateEvent::findOrFail($gateEventId);
    expect($gateEvent->event_id)->toBe($event->id)
        ->and($gateEvent->attendance_status)->toBeNull()
        ->and($gateEvent->uniform_status)->toBeNull();
});

it('switches gate event mode strictly at Asia/Manila start_time and end_time edges', function () {
    $sy = SchoolYear::where('is_current', true)->firstOrFail();
    Event::create([
        'school_year_id' => $sy->id,
        'name' => 'Window Edge Event',
        'event_type' => EventType::Major,
        'event_date' => '2026-12-14',
        'start_time' => '09:00:00',
        'end_time' => '11:00:00',
        'requires_ticket' => false,
        'requires_uniform_check' => false,
    ]);

    $edges = [
        ['2026-12-14 08:59:59', false, true],
        ['2026-12-14 09:00:00', true, false],
        ['2026-12-14 11:00:00', true, false],
        ['2026-12-14 11:00:01', false, true],
    ];

    foreach ($edges as [$manilaTime, $expectedActive, $expectedToggle]) {
        CarbonImmutable::setTestNow(CarbonImmutable::parse($manilaTime, 'Asia/Manila')->utc());
        $res = $this->actingAs($this->guardUser)->getJson('/gate/state')->assertOk();
        $res->assertJsonPath('attendance.toggle', $expectedToggle);
        if ($expectedActive) {
            $res->assertJsonPath('event.name', 'Window Edge Event');
        } else {
            $res->assertJsonPath('event', null);
        }
    }
});

it('auto-approves faculty and employee scans during a ticketed event without EventUnpaid', function () {
    $nowManila = CarbonImmutable::parse('2026-12-14 14:00:00', 'Asia/Manila');
    CarbonImmutable::setTestNow($nowManila->utc());

    $sy = SchoolYear::where('is_current', true)->firstOrFail();
    $event = Event::create([
        'school_year_id' => $sy->id,
        'name' => 'Ticketed Major Event',
        'event_type' => EventType::Major,
        'event_date' => '2026-12-14',
        'requires_ticket' => true,
        'requires_uniform_check' => true,
    ]);

    $box = [[0, 0], [9, 0], [9, 9], [0, 9]];
    Http::fake([
        '*/ocr' => Http::sequence()
            ->push([
                'lines' => [
                    ['text' => 'LAGUNA COLLEGE FACULTY', 'confidence' => 0.99, 'box' => $box],
                    ['text' => 'CARLA M. REYES', 'confidence' => 0.97, 'box' => $box],
                    ['text' => 'FAC-9001', 'confidence' => 0.96, 'box' => $box],
                ],
                'mean_confidence' => 0.97,
                'type_hint' => 'lc_card',
            ])
            ->push([
                'lines' => [
                    ['text' => 'LAGUNA COLLEGE STAFF', 'confidence' => 0.99, 'box' => $box],
                    ['text' => 'RICARDO S. BAUTISTA', 'confidence' => 0.97, 'box' => $box],
                    ['text' => 'EMP-9001', 'confidence' => 0.96, 'box' => $box],
                ],
                'mean_confidence' => 0.97,
                'type_hint' => 'lc_card',
            ]),
        '*/crops/*' => Http::response('JPEGBYTES', 200),
    ]);

    $facRes = postGateScan($this)->assertOk()->assertJsonPath('result', 'approved');
    $facEvent = GateEvent::findOrFail($facRes->json('event_id'));
    expect($facEvent->event_id)->toBe($event->id)
        ->and($facEvent->flags)->toBeEmpty();

    $empRes = postGateScan($this)->assertOk()->assertJsonPath('result', 'approved');
    $empEvent = GateEvent::findOrFail($empRes->json('event_id'));
    expect($empEvent->event_id)->toBe($event->id)
        ->and($empEvent->flags)->toBeEmpty();
});

it('never activates event mode for a cancelled event across currentActive, scans, and guard/student screens', function () {
    $nowManila = CarbonImmutable::parse('2026-12-14 14:00:00', 'Asia/Manila');
    CarbonImmutable::setTestNow($nowManila->utc());

    $sy = SchoolYear::where('is_current', true)->firstOrFail();
    Event::create([
        'school_year_id' => $sy->id,
        'name' => 'Cancelled Ticketed Gala',
        'event_type' => EventType::Major,
        'event_date' => '2026-12-14',
        'requires_ticket' => true,
        'requires_uniform_check' => true,
        'cancelled_at' => $nowManila->subHour()->utc(),
    ]);

    expect(Event::currentActive())->toBeNull();

    // Guard attendance toggle stays enabled and event banner stays null
    $this->actingAs($this->guardUser)->getJson('/gate/state')
        ->assertOk()
        ->assertJsonPath('event', null)
        ->assertJsonPath('attendance.toggle', true);

    $this->actingAs($this->guardUser)
        ->postJson('/gate/attendance-mode', ['status' => 'late'])
        ->assertOk();

    // Student screen has no event banner
    $screen = $this->actingAs($this->guardUser)->getJson('/gate/screen-state')->assertOk();
    expect($screen->json())->not->toHaveKey('event');

    // Regular student scan gets no event_id, no EventUnpaid flag, and normal attendance stamp
    fakeStudentOcr('H24-0137', 'JUAN MIGUEL C. DE GUZMAN');
    $res = postGateScan($this)->assertOk()->assertJsonPath('result', 'approved');
    $gateEvent = GateEvent::findOrFail($res->json('event_id'));

    expect($gateEvent->event_id)->toBeNull()
        ->and($gateEvent->attendance_status)->toBe(AttendanceStatus::Late)
        ->and($gateEvent->flags->pluck('reason')->all())->not->toContain(FlagReason::EventUnpaid);
});
