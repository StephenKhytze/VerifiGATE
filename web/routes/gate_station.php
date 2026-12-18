<?php

use App\Http\Controllers\Station\StationScanController;
use App\Http\Controllers\Station\StationSignalController;
use Illuminate\Support\Facades\Route;

// Mounted under /api/station (see bootstrap/app.php).
// Authenticated by X-Station-Token header (EnsureStationToken), called by python/services/id-capture/capture.py.
Route::post('scans', StationScanController::class)->middleware('station');
Route::post('signal', StationSignalController::class)->middleware('station');
