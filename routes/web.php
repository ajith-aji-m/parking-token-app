<?php

use App\Http\Controllers\Admin\AttendantActivityController;
use App\Http\Controllers\Admin\AttendantController;
use App\Http\Controllers\Admin\BranchController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\RateController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => auth()->check() ? to_route('dashboard') : Inertia::render('welcome'))->name('home');

// Admin web app. Attendants never sign in here; they use the mobile app.
Route::middleware(['auth', 'admin'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::resource('branches', BranchController::class)->except(['destroy'])->parameters(['branches' => 'branch']);

    Route::get('attendants/activity', AttendantActivityController::class)->name('attendants.activity');
    Route::resource('attendants', AttendantController::class)->except(['show', 'destroy']);
    Route::patch('attendants/{attendant}/toggle', [AttendantController::class, 'toggle'])->name('attendants.toggle');

    Route::get('rates', [RateController::class, 'index'])->name('rates.index');
    Route::post('branches/{branch}/vehicle-types', [RateController::class, 'storeVehicleType'])->name('vehicle-types.store');
    Route::post('vehicle-types/{vehicleType}/rate', [RateController::class, 'storeRule'])->name('rate-rules.store');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
