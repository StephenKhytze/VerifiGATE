<?php

use App\Models\Guardian;
use App\Services\Pickup\PickupRules;
use Database\Seeders\GateDemoSeeder;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'verifigate.station_token' => 't',
        'verifigate.ocr.url' => 'http://127.0.0.1:8001',
        'verifigate.ocr.token' => 'x',
        'verifigate.visitors.name_cache_store' => 'array',
    ]);
    $this->seed(GateDemoSeeder::class);
});

function guardianActiveLine(string $text, int $y): array
{
    return ['text' => $text, 'confidence' => 0.97, 'box' => [[0, $y], [90, $y], [90, $y + 9], [0, $y + 9]]];
}

function guardianActiveScan($test): int
{
    Http::fake(['*/ocr' => Http::response([
        'lines' => [
            guardianActiveLine('LAST NAME', 0),
            guardianActiveLine('DE GUZMAN', 20),
            guardianActiveLine('GIVEN NAMES', 40),
            guardianActiveLine('ELENA', 60),
        ],
        'mean_confidence' => 0.97,
        'type_hint' => 'national_id',
    ])]);

    return $test->call('POST', '/api/station/scans?attempt=1', [], [], [],
        ['HTTP_X_STATION_TOKEN' => 't', 'CONTENT_TYPE' => 'image/jpeg'], 'jpeg-bytes')
        ->assertOk()->json('event_id');
}

it('treats the seeded guardian as active', function () {
    expect(Guardian::where('first_name', 'ELENA')->firstOrFail()->is_active)->toBeTrue();
});

it('lists nobody for a deactivated guardian', function () {
    $elena = Guardian::where('first_name', 'ELENA')->firstOrFail();
    Guardian::whereKey($elena->id)->update(['is_active' => false]);

    expect((new PickupRules)->eligibleStudents($elena->fresh()))->toHaveCount(0);
});

it('does not match a deactivated guardian on a National ID', function () {
    $elena = Guardian::where('first_name', 'ELENA')->firstOrFail();
    Guardian::whereKey($elena->id)->update(['is_active' => false]);

    $id = guardianActiveScan($this);

    $this->assertDatabaseHas('gate_events', ['id' => $id, 'person_type' => 'visitor', 'guardian_id' => null]);
    $this->assertDatabaseHas('gate_event_flags', ['gate_event_id' => $id, 'reason' => 'visitor_no_pickup_authorization']);
});

it('matches a guardian again once reactivated', function () {
    $elena = Guardian::where('first_name', 'ELENA')->firstOrFail();
    Guardian::whereKey($elena->id)->update(['is_active' => false]);
    Guardian::whereKey($elena->id)->update(['is_active' => true]);

    $id = guardianActiveScan($this);

    $this->assertDatabaseHas('gate_events', ['id' => $id, 'guardian_id' => $elena->id]);
    $this->assertDatabaseMissing('gate_event_flags', ['gate_event_id' => $id, 'reason' => 'visitor_no_pickup_authorization']);
});
