<?php

use App\Http\Controllers\Api\ConfigController;
use App\Http\Controllers\Api\GateHomeController;
use App\Http\Controllers\Api\GateSessionController;
use App\Http\Controllers\Api\OwnerController;
use App\Http\Controllers\Api\ShiftController;
use App\Http\Controllers\Api\SyncController;
use App\Http\Controllers\Api\VisitLookupController;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

// The gate app. AttendantAccess limits wrong PINs for each phone number.
Route::post('login', [GateSessionController::class, 'store'])->name('api.login');

// Signing out works even for someone who was just switched off.
Route::post('logout', [GateSessionController::class, 'destroy'])->middleware('auth:sanctum')->name('api.logout');

// Lets the app join live channels with its token. routes/channels.php decides who may join which.
Broadcast::routes(['middleware' => ['auth:sanctum']]);

Route::middleware(['auth:sanctum', 'attendant'])->group(function () {
    Route::get('config', ConfigController::class)->name('api.config');
    Route::post('sync', SyncController::class)->name('api.sync');
    Route::get('home', [GateHomeController::class, 'home'])->name('api.home');
    Route::get('visits/inside', [GateHomeController::class, 'inside'])->name('api.visits.inside');
    Route::get('visits/lookup', VisitLookupController::class)->name('api.visits.lookup');

    Route::get('shift', [ShiftController::class, 'show'])->name('api.shift');
    Route::post('shifts', [ShiftController::class, 'start'])->name('api.shifts.start');
    Route::post('shifts/{shift}/end', [ShiftController::class, 'end'])->whereNumber('shift')->name('api.shifts.end');
});

// The app's owner screens, for admins.
Route::prefix('owner')->name('api.owner.')->group(function () {
    Route::post('login', [OwnerController::class, 'login'])->name('login');

    Route::middleware(['auth:sanctum', 'owner'])->group(function () {
        Route::get('today', [OwnerController::class, 'today'])->name('today');
        Route::get('inside', [OwnerController::class, 'inside'])->name('inside');
        Route::get('history', [OwnerController::class, 'history'])->name('history');
        Route::get('attendants', [OwnerController::class, 'attendants'])->name('attendants');
        Route::patch('attendants/{attendant}', [OwnerController::class, 'setAttendantActive'])->name('attendants.active');
    });
});
