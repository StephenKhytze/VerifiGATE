<?php

use App\Http\Controllers\Reports\DashboardController;
use Illuminate\Support\Facades\Route;

// Mounted under /dashboard with web + auth middleware (see bootstrap/app.php).
// Frontend pages: resources/js/pages/reports/admin.tsx, faculty.tsx, & print.tsx.
// Printing is checked in the controller: it needs the role's dashboard permission and reports.export.
Route::get('faculty', [DashboardController::class, 'faculty'])
    ->middleware('can:reports.faculty_dashboard')
    ->name('reports.faculty');
Route::get('admin', [DashboardController::class, 'admin'])
    ->middleware('can:reports.admin_dashboard')
    ->name('reports.admin');
Route::get('{role}/print', [DashboardController::class, 'print'])
    ->whereIn('role', ['faculty', 'admin'])
    ->name('reports.print');
