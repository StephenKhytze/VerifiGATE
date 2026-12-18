<?php

use App\Http\Controllers\Station\GateStateController;
use App\Http\Controllers\Station\GuardActionsController;
use App\Http\Controllers\Station\GuardDecisionController;
use App\Http\Controllers\Station\IdImageController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Mounted under /gate with web + auth middleware (see bootstrap/app.php).
// Frontend pages: resources/js/pages/gate/guard.tsx & screen.tsx.
// Everything needs gate.guard_screen; manual entry and identify also need gate.manual_entry.
Route::middleware('can:gate.guard_screen')->group(function () {
    Route::get('guard', fn () => Inertia::render('gate/guard'))->name('gate.guard');
    Route::get('screen', fn () => Inertia::render('gate/screen'))->name('gate.screen');

    Route::get('state', [GateStateController::class, 'guard']);
    Route::get('screen-state', [GateStateController::class, 'screen']);
    Route::get('events/{event}/id-image', IdImageController::class);
    Route::get('events/{event}/history', [GateStateController::class, 'history']);
    Route::get('people/search', [GuardActionsController::class, 'search']);
    Route::post('attendance-mode', [GuardActionsController::class, 'attendanceMode']);
    Route::post('events/{event}/decision', GuardDecisionController::class)->name('gate.events.decision');

    Route::middleware('can:gate.manual_entry')->group(function () {
        Route::post('events/manual', [GuardActionsController::class, 'manual']);
        Route::post('events/{event}/identify', [GuardActionsController::class, 'identify']);
    });
});
