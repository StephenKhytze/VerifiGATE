<?php

use App\Http\Controllers\Reports\DashboardController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\ForcedPasswordChangeController;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
});

Route::middleware('auth')->group(function () {
    Route::get('change-password', [ForcedPasswordChangeController::class, 'edit'])
        ->name('password.change');
    Route::put('change-password', [ForcedPasswordChangeController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('password.change.update');
});

require __DIR__.'/settings.php';
