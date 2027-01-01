<?php

use App\Http\Controllers\Api\ConfigController;
use App\Http\Controllers\Api\GateSessionController;
use App\Http\Controllers\Api\ShiftController;
use App\Http\Controllers\Api\SyncController;
use App\Http\Controllers\Api\VisitLookupController;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

// The gate app. AttendantAccess limits wrong PINs for each phone number.
Route::post('login', [GateSessionController::class, 'store'])->name('api.login');

// Signing out works even for someone who was just switched off.
Route::post('logout', [GateSessionController::class, 'destroy'])->middleware('auth:sanctum')->name('api.logout');

Route::middleware(['auth:sanctum', 'attendant'])->group(function () {
    Route::get('config', ConfigController::class)->name('api.config');
    Route::post('sync', SyncController::class)->name('api.sync');
    Route::get('visits/lookup', VisitLookupController::class)->name('api.visits.lookup');

    Route::get('shift', [ShiftController::class, 'show'])->name('api.shift');
    Route::post('shifts', [ShiftController::class, 'start'])->name('api.shifts.start');
    Route::post('shifts/{shift}/end', [ShiftController::class, 'end'])->whereNumber('shift')->name('api.shifts.end');

    // Lets the app join its branch's presence channel with its token.
    Broadcast::routes(['middleware' => []]);
});
