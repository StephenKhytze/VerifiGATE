<?php

use App\Models\User;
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

function visitorApprovalLine(string $text, int $y = 0, float $confidence = 0.97): array
{
    return ['text' => $text, 'confidence' => $confidence, 'box' => [[0, $y], [90, $y], [90, $y + 9], [0, $y + 9]]];
}

function visitorApprovalScan($test, array $lines, string $hint): int
{
    Http::fake(['*/ocr' => Http::response(['lines' => $lines, 'mean_confidence' => 0.97, 'type_hint' => $hint])]);

    return $test->call('POST', '/api/station/scans?attempt=1', [], [], [],
        ['HTTP_X_STATION_TOKEN' => 't', 'CONTENT_TYPE' => 'image/jpeg'], 'jpeg-bytes')
        ->assertOk()->assertJsonPath('result', 'pending')->json('event_id');
}

function visitorApprovalVisitor($test): int
{
    return visitorApprovalScan($test, [
        visitorApprovalLine('LAST NAME', 0),
        visitorApprovalLine('SANTOS', 20),
        visitorApprovalLine('GIVEN NAMES', 40),
        visitorApprovalLine('PEDRO', 60),
    ], 'national_id');
}

function visitorApprovalLimitedGuard(): User
{
    config(['verifigate.accounts.role_defaults.guard' => ['gate.guard_screen', 'events.view']]);

    return User::factory()->guard()->create();
}

it('lets a guard with the pickup permission approve a visitor', function () {
    $id = visitorApprovalVisitor($this);
    $this->actingAs(User::factory()->guard()->create());

    $this->postJson("/gate/events/{$id}/decision", ['decision' => 'approve'])
        ->assertOk()->assertJsonPath('status', 'approved');
});

it('refuses to approve a visitor without the pickup permission', function () {
    $id = visitorApprovalVisitor($this);
    $this->actingAs(visitorApprovalLimitedGuard());

    $this->postJson("/gate/events/{$id}/decision", ['decision' => 'approve'])->assertForbidden();

    $this->assertDatabaseHas('gate_events', ['id' => $id, 'status' => 'pending']);
});

it('still lets that guard deny a visitor', function () {
    $id = visitorApprovalVisitor($this);
    $this->actingAs(visitorApprovalLimitedGuard());

    $this->postJson("/gate/events/{$id}/decision", ['decision' => 'deny'])
        ->assertOk()->assertJsonPath('status', 'flagged');
});

it('does not change how a student entry is approved', function () {
    config(['verifigate.uniform_mode' => 'unavailable']);
    $id = visitorApprovalScan($this, [
        visitorApprovalLine('LAGUNA COLLEGE', 0, 0.99),
        visitorApprovalLine('JUAN MIGUEL C. DE GUZMAN'),
        visitorApprovalLine('Student No.: H24-0137', 0, 0.96),
    ], 'lc_card');
    $this->actingAs(visitorApprovalLimitedGuard());

    $this->postJson("/gate/events/{$id}/decision", ['decision' => 'approve'])
        ->assertOk()->assertJsonPath('status', 'approved_flagged_uniform');
});
