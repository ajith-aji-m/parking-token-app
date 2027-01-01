<?php

use App\Http\Controllers\Admin\AttendantActivityController;
use App\Http\Controllers\Admin\AttendantController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BranchController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\RateController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\ReportExportController;
use App\Http\Controllers\Admin\ShiftController;
use App\Http\Controllers\Admin\VehicleTypeController;
use App\Http\Controllers\Admin\VisitController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\TicketPaymentController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => auth()->check() ? to_route('dashboard') : Inertia::render('welcome'))->name('home');

// The attendants' page. It signs in and works through the gate API. The headers let its
// plate scanner use more than one processor core.
Route::get('gate', fn (Request $request) => Inertia::render('gate')->toResponse($request)->withHeaders([
    'Cross-Origin-Opener-Policy' => 'same-origin',
    'Cross-Origin-Embedder-Policy' => 'credentialless',
]))->name('gate');

// The QR on a ticket opens this, without signing in.
Route::get('t/{visit}', TicketController::class)->name('ticket')->whereUuid('visit')->middleware('throttle:ticket');
// Called by the ticket page and by Razorpay, which have no session. Signatures protect them instead.
Route::withoutMiddleware('web')->group(function () {
    Route::post('t/{visit}/order', [TicketPaymentController::class, 'order'])->name('ticket.order')->whereUuid('visit')->middleware('throttle:ticket');
    Route::post('t/{visit}/verify', [TicketPaymentController::class, 'verify'])->name('ticket.verify')->whereUuid('visit')->middleware('throttle:ticket');
    Route::post('webhooks/payments', [TicketPaymentController::class, 'webhook'])->name('webhooks.payments');
});

// Admin web app. Attendants never sign in here; they use the mobile app.
Route::middleware(['auth', 'admin'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('visits/inside', [VisitController::class, 'inside'])->name('visits.inside');
    Route::get('visits/history', [VisitController::class, 'history'])->name('visits.history');
    Route::get('visits/{visit}', [VisitController::class, 'show'])->name('visits.show')->whereUuid('visit');
    Route::patch('visits/{visit}/plate', [VisitController::class, 'correctPlate'])->name('visits.plate')->whereUuid('visit');
    Route::patch('visits/{visit}/close', [VisitController::class, 'close'])->name('visits.close')->whereUuid('visit');
    Route::patch('visits/{visit}/cancel', [VisitController::class, 'cancel'])->name('visits.cancel')->whereUuid('visit');

    Route::resource('branches', BranchController::class)->except(['destroy'])->parameters(['branches' => 'branch']);

    Route::get('attendants/activity', AttendantActivityController::class)->name('attendants.activity');
    Route::resource('attendants', AttendantController::class)->except(['show', 'destroy']);
    Route::patch('attendants/{attendant}/toggle', [AttendantController::class, 'toggle'])->name('attendants.toggle');

    Route::get('payments', [PaymentController::class, 'index'])->name('payments.index');
    Route::get('audit', AuditLogController::class)->name('audit.index');
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::post('reports/exports', [ReportExportController::class, 'store'])->name('reports.exports.store');
    Route::get('reports/exports/{export}', [ReportExportController::class, 'download'])->name('reports.exports.download')->whereUuid('export');

    Route::get('shifts', [ShiftController::class, 'index'])->name('shifts.index');
    Route::patch('shifts/{shift}/check', [ShiftController::class, 'check'])->name('shifts.check');

    Route::get('rates', [RateController::class, 'index'])->name('rates.index');
    Route::post('branches/{branch}/copy-rates', [RateController::class, 'copy'])->name('rates.copy');
    Route::post('branches/{branch}/vehicle-types', [VehicleTypeController::class, 'store'])->name('vehicle-types.store');
    Route::put('branches/{branch}/vehicle-types/order', [VehicleTypeController::class, 'reorder'])->name('vehicle-types.reorder');
    Route::patch('vehicle-types/{vehicleType}/name', [VehicleTypeController::class, 'rename'])->name('vehicle-types.rename');
    Route::patch('vehicle-types/{vehicleType}/active', [VehicleTypeController::class, 'active'])->name('vehicle-types.active');
    Route::post('vehicle-types/{vehicleType}/rate', [RateController::class, 'storeRule'])->name('rate-rules.store');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
