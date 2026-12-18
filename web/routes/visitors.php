<?php

use App\Http\Controllers\Visitors\GuardianController;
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
