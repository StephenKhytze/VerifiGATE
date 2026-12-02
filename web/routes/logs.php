<?php

use App\Http\Controllers\Logs\SchoolLogsController;
use Illuminate\Support\Facades\Route;

// Mounted under /logs with web + auth middleware (see bootstrap/app.php).
// TODO: add the admin role check once the accounts module defines how roles work.
Route::get('/', [SchoolLogsController::class, 'index'])->name('school-logs.index');