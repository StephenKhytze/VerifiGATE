<?php

use App\Http\Controllers\Accounts\AccountController;
use App\Http\Controllers\Accounts\AccountPermissionController;
use App\Http\Controllers\Accounts\OwnerController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Accounts\AuditLogController;

// Mounted under /accounts with web + auth middleware (see bootstrap/app.php).
Route::get('/', [AccountController::class, 'index'])
    ->middleware('can:accounts.view')
    ->name('accounts.index');

Route::post('/', [AccountController::class, 'store'])
    ->middleware('can:accounts.create')
    ->name('accounts.store');

// Needs accounts.create or accounts.edit; the controller checks that.
Route::get('owners', [OwnerController::class, 'index'])
    ->name('accounts.owners');

Route::get('audit-log', [AuditLogController::class, 'index'])
    ->middleware('can:accounts.audit_log')
    ->name('accounts.audit');

Route::put('{user}', [AccountController::class, 'update'])
    ->whereNumber('user')
    ->middleware('can:accounts.edit')
    ->name('accounts.update');

Route::post('{user}/password', [AccountController::class, 'resetPassword'])
    ->whereNumber('user')
    ->middleware('can:accounts.edit')
    ->name('accounts.password.reset');

Route::post('{user}/deactivate', [AccountController::class, 'deactivate'])
    ->whereNumber('user')
    ->middleware('can:accounts.deactivate')
    ->name('accounts.deactivate');

Route::post('{user}/reactivate', [AccountController::class, 'reactivate'])
    ->whereNumber('user')
    ->middleware('can:accounts.deactivate')
    ->name('accounts.reactivate');

Route::get('{user}/permissions', [AccountPermissionController::class, 'show'])
    ->whereNumber('user')
    ->middleware('can:accounts.view')
    ->name('accounts.permissions.show');

Route::put('{user}/permissions', [AccountPermissionController::class, 'update'])
    ->whereNumber('user')
    ->middleware('can:accounts.manage_permissions')
    ->name('accounts.permissions.update');
