<?php

use App\Http\Controllers\Accounts\AccountController;
use Illuminate\Support\Facades\Route;

// Mounted under /accounts with web + auth middleware (see bootstrap/app.php).
Route::get('/', [AccountController::class, 'index'])
    ->middleware('can:accounts.view')
    ->name('accounts.index');
