<?php

use App\Http\Controllers\Visitors\GuardianController;
use App\Http\Controllers\Visitors\StudentAuthorizationController;
use Illuminate\Support\Facades\Route;

// Mounted under /visitors with web + auth middleware (see bootstrap/app.php).
Route::get('/', [GuardianController::class, 'index'])
    ->middleware('can:visitors.view')
    ->name('visitors.index');

Route::post('/', [GuardianController::class, 'store'])
    ->middleware('can:visitors.manage')
    ->name('visitors.store');

Route::put('{guardian}', [GuardianController::class, 'update'])
    ->whereNumber('guardian')
    ->middleware('can:visitors.manage')
    ->name('visitors.update');

Route::post('{guardian}/deactivate', [GuardianController::class, 'deactivate'])
    ->whereNumber('guardian')
    ->middleware('can:visitors.manage')
    ->name('visitors.deactivate');

Route::post('{guardian}/reactivate', [GuardianController::class, 'reactivate'])
    ->whereNumber('guardian')
    ->middleware('can:visitors.manage')
    ->name('visitors.reactivate');

Route::get('students', [StudentAuthorizationController::class, 'index'])
    ->middleware('can:visitors.view')
    ->name('visitors.students.index');

Route::get('students/{student}', [StudentAuthorizationController::class, 'show'])
    ->whereNumber('student')
    ->middleware('can:visitors.view')
    ->name('visitors.students.show');

Route::get('students/{student}/guardians', [StudentAuthorizationController::class, 'guardians'])
    ->whereNumber('student')
    ->middleware('can:visitors.manage')
    ->name('visitors.students.guardians');

Route::post('students/{student}/authorizations', [StudentAuthorizationController::class, 'store'])
    ->whereNumber('student')
    ->middleware('can:visitors.manage')
    ->name('visitors.students.authorizations.store');

Route::post('authorizations/{authorization}/remove', [StudentAuthorizationController::class, 'remove'])
    ->whereNumber('authorization')
    ->middleware('can:visitors.manage')
    ->name('visitors.authorizations.remove');
