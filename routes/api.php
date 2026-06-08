<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BlockedTimeController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\BranchController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\PlatformController;
use App\Http\Controllers\Api\PublicBookingController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Controllers\Api\StaffController;
use App\Http\Controllers\Api\TenantController;
use App\Http\Controllers\Api\TenantUserController;
use App\Http\Controllers\Api\WorkingHourController;
use Illuminate\Support\Facades\Route;

Route::get('/ping', fn () => response()->json([
    'message' => 'pong',
    'app' => config('app.name'),
    'time' => now()->toIso8601String(),
]));

Route::middleware(['auth:sanctum', 'platform.admin'])->prefix('platform')->group(function () {
    Route::get('/stats', [PlatformController::class, 'stats']);
    Route::get('/tenants', [PlatformController::class, 'tenants']);
    Route::post('/tenants', [PlatformController::class, 'storeTenant']);
    Route::patch('/tenants/{tenant}', [PlatformController::class, 'updateTenant']);
    Route::delete('/tenants/{tenant}', [PlatformController::class, 'destroyTenant']);

    Route::get('/tenants/{tenant}/users', [PlatformController::class, 'tenantUsers']);
    Route::post('/tenants/{tenant}/users', [PlatformController::class, 'attachUser']);
    Route::patch('/tenants/{tenant}/users/{user}', [PlatformController::class, 'updateTenantUser']);
    Route::delete('/tenants/{tenant}/users/{user}', [PlatformController::class, 'detachTenantUser']);

    Route::post('/tenants/{tenant}/impersonate', [PlatformController::class, 'impersonate']);
    Route::post('/stop-impersonating', [PlatformController::class, 'stopImpersonating']);

    Route::get('/bookings', [PlatformController::class, 'platformBookings']);
});

Route::get('/public/{slug}', [PublicBookingController::class, 'show']);
Route::get('/public/{slug}/availability', [PublicBookingController::class, 'availability']);
Route::post('/public/{slug}/bookings', [PublicBookingController::class, 'store']);

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::post('/logout', [AuthController::class, 'logout']);

Route::middleware(['auth:sanctum', 'tenant'])->group(function () {
    Route::get('/tenants', [TenantController::class, 'index']);
    Route::get('/tenants/current', [TenantController::class, 'current']);
    Route::post('/tenants/switch', [TenantController::class, 'switch']);
    Route::get('/user', [AuthController::class, 'me']);

    Route::apiResource('branches', BranchController::class);
    Route::apiResource('services', ServiceController::class);
    Route::apiResource('staff', StaffController::class);
    Route::apiResource('customers', CustomerController::class);
    Route::apiResource('working-hours', WorkingHourController::class);
    Route::apiResource('blocked-times', BlockedTimeController::class);

    Route::get('/bookings/availability', [BookingController::class, 'availability']);
    Route::patch('/bookings/{booking}/cancel', [BookingController::class, 'cancel']);
    Route::patch('/bookings/{booking}/confirm', [BookingController::class, 'confirm']);
    Route::patch('/bookings/{booking}/reschedule', [BookingController::class, 'reschedule']);
    Route::patch('/bookings/{booking}/complete', [BookingController::class, 'complete']);
    Route::patch('/bookings/{booking}/no-show', [BookingController::class, 'noShow']);
    Route::apiResource('bookings', BookingController::class);

    Route::get('/dashboard/summary', [DashboardController::class, 'summary']);
    Route::get('/dashboard/upcoming', [DashboardController::class, 'upcoming']);
    Route::get('/dashboard/top-services', [DashboardController::class, 'topServices']);
    Route::get('/dashboard/staff-load', [DashboardController::class, 'staffLoad']);
    Route::get('/dashboard/week-activity', [DashboardController::class, 'weekActivity']);

    Route::get('/reports/bookings', [ReportController::class, 'bookings']);
    Route::get('/reports/bookings.csv', [ReportController::class, 'exportCsv']);
    Route::get('/reports/summary', [ReportController::class, 'summary']);

    Route::get('/tenant-users', [TenantUserController::class, 'index']);
    Route::post('/tenant-users', [TenantUserController::class, 'store']);
    Route::patch('/tenant-users/{user}', [TenantUserController::class, 'update']);
    Route::delete('/tenant-users/{user}', [TenantUserController::class, 'destroy']);
    Route::post('/tenant-users/{user}/reset-password', [TenantUserController::class, 'resetPassword']);
});
