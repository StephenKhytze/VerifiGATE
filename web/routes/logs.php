<?php

use App\Http\Controllers\Logs\SchoolLogsController;
use Illuminate\Support\Facades\Route;

// Mounted under /logs with web + auth middleware (see bootstrap/app.php).
// Frontend page: resources/js/pages/school-logs/index.tsx.
Route::get('/', [SchoolLogsController::class, 'index'])
    ->middleware('can:gate.view_logs')
    ->name('school-logs.index');