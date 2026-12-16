<?php

use App\Models\Student;
use App\Models\User;
use Database\Seeders\GateDemoSeeder;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'verifigate.station_token' => 't',
        'verifigate.ocr.url' => 'http://127.0.0.1:8001',
        'verifigate.ocr.token' => 'x',
        'verifigate.uniform_mode' => 'stub_compliant',
    ]);
    $this->seed(GateDemoSeeder::class);
});

function importantPanelLine(string $text, float $confidence = 0.97): array
{
    return ['text' => $text, 'confidence' => $confidence, 'box' => [[0, 0], [9, 0], [9, 9], [0, 9]]];
}

function importantPanelOcr(array $lines, string $hint = 'lc_card'): array
{
    return ['lines' => $lines, 'mean_confidence' => 0.97, 'type_hint' => $hint];
}

function importantPanelStudentLines(bool $withSchoolText): array
{
    $lines = [
        importantPanelLine('JUAN MIGUEL C. DE GUZMAN'),
        importantPanelLine('Student No.: H24-0137', 0.96),
    ];

    return $withSchoolText ? [importantPanelLine('LAGUNA COLLEGE', 0.99), ...$lines] : $lines;
}

function importantPanelScan($test, int $attempt = 2)
{
    return $test->call('POST', "/api/station/scans?attempt={$attempt}", [], [], [],
        ['HTTP_X_STATION_TOKEN' => 't', 'CONTENT_TYPE' => 'image/jpeg'], 'jpeg-bytes');
}

it('shows a wrong ID in the Important panel', function () {
    Http::fake(['*/ocr' => Http::response(importantPanelOcr(importantPanelStudentLines(false)))]);
    $id = importantPanelScan($this)->assertOk()->assertJsonPath('result', 'flagged')->json('event_id');
    $student = Student::where('student_number', 'H24-0137')->firstOrFail();
    $this->actingAs(User::factory()->create());

    $this->getJson('/gate/state')->assertOk()
        ->assertJsonPath('important.0.id', $id)
        ->assertJsonPath('important.0.label', 'Not a Laguna College ID')
        ->assertJsonPath('important.0.tone', 'red')
        ->assertJsonPath('important.0.icon', 'x')
        ->assertJsonPath('important.0.name', $student->displayName())
        ->assertJsonPath('important.0.identifier', 'H24-0137');
});

it('keeps only today wrong IDs in the Important panel', function () {
    Http::fake(['*/ocr' => Http::response(importantPanelOcr(importantPanelStudentLines(false)))]);
    importantPanelScan($this)->assertOk();
    $this->actingAs(User::factory()->create());

    $this->travel(1)->day();

    $this->getJson('/gate/state')->assertOk()->assertJsonCount(0, 'important');
});

it('does not treat a guard denial as a wrong-ID alert', function () {
    config(['verifigate.uniform_mode' => 'unavailable']);
    Http::fake(['*/ocr' => Http::response(importantPanelOcr(importantPanelStudentLines(true)))]);
    $id = importantPanelScan($this, 1)->assertOk()->assertJsonPath('result', 'pending')->json('event_id');
    $this->actingAs(User::factory()->create());
    $this->postJson("/gate/events/{$id}/decision", ['decision' => 'deny'])->assertOk();

    $this->getJson('/gate/state')->assertOk()->assertJsonCount(0, 'important');
});

it('lists the newest wrong ID first', function () {
    Http::fakeSequence('*/ocr')
        ->push(importantPanelOcr(importantPanelStudentLines(false)))
        ->push(importantPanelOcr([importantPanelLine('CARLA M. REYES'), importantPanelLine('FAC-9001')], 'unknown'));
    importantPanelScan($this)->assertOk()->assertJsonPath('result', 'flagged');
    $this->travel(5)->minutes();
    importantPanelScan($this)->assertOk()->assertJsonPath('result', 'flagged');
    $this->actingAs(User::factory()->create());

    $this->getJson('/gate/state')->assertOk()
        ->assertJsonCount(2, 'important')
        ->assertJsonPath('important.0.identifier', 'FAC-9001')
        ->assertJsonPath('important.1.identifier', 'H24-0137');
});
