<?php

use App\Http\Controllers\Records\RecordListController;
use Illuminate\Support\Facades\Route;

Route::get('/', [RecordListController::class, 'index'])
    ->middleware('can:student_records.view')
    ->name('record-list.index');