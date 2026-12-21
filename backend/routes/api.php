<?php

use App\Http\Controllers\Api\AdminBookingController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BootstrapController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\FieldController;
use App\Http\Controllers\Api\InternalSweepController;
use App\Http\Controllers\Api\MemberController;
use App\Http\Controllers\Api\PriceRuleController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ScheduleController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\SlotBlockController;
use App\Http\Controllers\Api\VenueController;
use Illuminate\Support\Facades\Route;

// ---- Publik ----
Route::get('/bootstrap', [BootstrapController::class, 'index']);
Route::get('/venue', [VenueController::class, 'show']);
Route::get('/schedule', [ScheduleController::class, 'index']);
Route::middleware('throttle:booking-create')->post('/bookings', [BookingController::class, 'store']);
Route::middleware('throttle:booking-lookup')->get('/bookings/{code}', [BookingController::class, 'show']);

// ---- Internal (scheduler eksternal; dilindungi X-Scheduler-Secret) ----
Route::middleware('throttle:sweep')->post('/internal/sweep-expired', InternalSweepController::class);

// ---- Admin ----
Route::middleware('throttle:login')->post('/admin/login', [AuthController::class, 'login']);
Route::middleware(['auth:sanctum', 'throttle:admin'])->prefix('admin')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    Route::get('/bookings', [AdminBookingController::class, 'index']);
    Route::post('/bookings', [AdminBookingController::class, 'store']);
    Route::post('/bookings/{booking}/confirm-dp', [AdminBookingController::class, 'confirmDp']);
    Route::post('/bookings/{booking}/payments', [AdminBookingController::class, 'recordPayment']);
    Route::post('/bookings/{booking}/cancel', [AdminBookingController::class, 'cancel']);

    Route::get('/fields', [FieldController::class, 'index']);
    Route::post('/fields', [FieldController::class, 'store']);
    Route::put('/fields/{field}', [FieldController::class, 'update']);
    Route::delete('/fields/{field}', [FieldController::class, 'destroy']);
    Route::post('/fields/{field}/price-rules', [PriceRuleController::class, 'store']);
    Route::put('/price-rules/{priceRule}', [PriceRuleController::class, 'update']);
    Route::delete('/price-rules/{priceRule}', [PriceRuleController::class, 'destroy']);

    Route::get('/slot-blocks', [SlotBlockController::class, 'index']);
    Route::post('/slot-blocks', [SlotBlockController::class, 'store']);
    Route::delete('/slot-blocks/{slotBlock}', [SlotBlockController::class, 'destroy']);

    Route::get('/members', [MemberController::class, 'index']);
    Route::post('/members', [MemberController::class, 'store']);
    Route::put('/members/{member}', [MemberController::class, 'update']);
    Route::delete('/members/{member}', [MemberController::class, 'destroy']);

    Route::get('/settings', [SettingsController::class, 'show']);
    Route::put('/settings', [SettingsController::class, 'update']);

    Route::get('/reports/summary', [ReportController::class, 'summary']);
});
