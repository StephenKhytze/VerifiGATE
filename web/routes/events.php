<?php

use App\Http\Controllers\Events\EventAttendanceController;
use App\Http\Controllers\Events\EventManagementController;
use App\Http\Controllers\Events\EventPaymentController;
use Illuminate\Support\Facades\Route;

// Mounted under /events with web + auth middleware (see bootstrap/app.php).
// Frontend pages: resources/js/pages/events/index.tsx & attendance.tsx.
// Viewing /events requires events.manage or events.mark_payment (checked in controller).
Route::get('/', [EventManagementController::class, 'index'])
    ->name('events.index');

Route::get('attendance', [EventAttendanceController::class, 'index'])
    ->middleware('can:events.view')
    ->name('events.attendance');

Route::get('attendance/export', [EventAttendanceController::class, 'export'])
    ->middleware('can:events.view')
    ->name('events.attendance.export');

// Read-only event feed for Student Management teammate integration.
Route::get('feed', [EventManagementController::class, 'feed'])
    ->middleware('can:events.view')
    ->name('events.feed');

Route::get('overlaps', [EventManagementController::class, 'overlaps'])
    ->middleware('can:events.manage')
    ->name('events.overlaps');

Route::post('/', [EventManagementController::class, 'store'])
    ->middleware('can:events.manage')
    ->name('events.store');

Route::put('{event}', [EventManagementController::class, 'update'])
    ->whereNumber('event')
    ->middleware('can:events.manage')
    ->name('events.update');

Route::post('{event}/cancel', [EventManagementController::class, 'cancel'])
    ->whereNumber('event')
    ->middleware('can:events.manage')
    ->name('events.cancel');

Route::delete('{event}', [EventManagementController::class, 'destroy'])
    ->whereNumber('event')
    ->middleware('can:events.manage')
    ->name('events.destroy');

Route::get('{event}/letter', [EventManagementController::class, 'letter'])
    ->whereNumber('event')
    ->middleware('can:events.view')
    ->name('events.letter');

Route::get('{event}/payments', [EventPaymentController::class, 'index'])
    ->whereNumber('event')
    ->middleware('can:events.mark_payment')
    ->name('events.payments.index');

Route::post('{event}/payments', [EventPaymentController::class, 'update'])
    ->whereNumber('event')
    ->middleware('can:events.mark_payment')
    ->name('events.payments.update');
