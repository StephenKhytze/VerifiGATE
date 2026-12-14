<?php

use App\Enums\Gate\AttendanceStatus;
use App\Enums\Reports\Period;
use App\Models\GateEvent;
use App\Services\Reports\DashboardReports;
use App\Services\Reports\ReportPeriod;
use App\Support\SchoolClock;
use Database\Seeders\DashboardDemoSeeder;

beforeEach(function () {
    config(['verifigate.reports.mock.faculty' => ['name' => 'Sir Kyle', 'title' => 'Faculty', 'program' => 'BSIT', 'year' => 1]]);
});

it('fills a past week with data for both dashboards', function () {
    $this->seed(DashboardDemoSeeder::class);

    $lastWeek = ReportPeriod::for(Period::Weekly, SchoolClock::now()->subWeek());
    $faculty = app(DashboardReports::class)->faculty($lastWeek);
    $admin = app(DashboardReports::class)->admin($lastWeek);

    expect($faculty['cards']['present'])->toBeGreaterThan(0)
        ->and($faculty['cards']['late'])->toBeGreaterThan(0)
        ->and($faculty['records']['total'])->toBe(5 + 5)
        ->and($faculty['chart']['total'])->toBeGreaterThan(0)
        ->and($admin['cards']['present'])->toBeGreaterThan($faculty['cards']['present'])
        ->and($admin['cards']['late'])->toBeGreaterThan($faculty['cards']['late'])
        ->and($admin['extras']['visitors'])->toBeGreaterThan(0)
        ->and($admin['extras']['reg_card_scans'])->toBeGreaterThan(0);
});

it('stamps JHS and SHS arrivals after 7:15 as late and earlier ones on time', function () {
    $this->seed(DashboardDemoSeeder::class);

    $entries = GateEvent::query()
        ->where('id_type', 'DEMO')->where('direction', 'in')->where('person_type', 'student')
        ->whereHas('student.section', fn ($section) => $section->whereIn('level', ['junior_high', 'senior_high']))
        ->get(['scanned_at', 'attendance_status']);

    expect($entries)->not->toBeEmpty();

    foreach ($entries as $entry) {
        $isAfterCutoff = SchoolClock::local($entry->scanned_at)->format('H:i:s') > '07:15:00';

        expect($entry->attendance_status === AttendanceStatus::Late)->toBe($isAfterCutoff);
    }
});

it('replaces its own events when it is run again', function () {
    $this->seed(DashboardDemoSeeder::class);
    $first = GateEvent::where('id_type', 'DEMO')->count();

    $this->seed(DashboardDemoSeeder::class);
    $second = GateEvent::where('id_type', 'DEMO')->count();

    expect($first)->toBeGreaterThan(0)->and($second)->toBeLessThan($first * 2);
});
