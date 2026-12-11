<?php

use App\Http\Controllers\Logs\SchoolLogsController;
use Illuminate\Support\Facades\Route;

// Mounted under /logs with web + auth middleware (see bootstrap/app.php).
Route::get('/', [SchoolLogsController::class, 'index'])
    ->middleware('can:gate.view_logs')
    ->name('school-logs.index');