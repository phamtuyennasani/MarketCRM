<?php

use App\Http\Controllers\Api\V1\AuthController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('api.auth.login');
Route::middleware(['auth:sanctum', 'active', 'auth.device'])->group(function (): void {
    Route::post('/auth/logout', [AuthController::class, 'logout'])->name('api.auth.logout');
    Route::get('/me', [AuthController::class, 'me'])->name('api.me');
    Route::get('/sites', [AuthController::class, 'sites'])->name('api.sites');
    Route::get('/me/permissions', [AuthController::class, 'permissions'])->name('api.me.permissions');
    Route::delete('/auth/devices/{device}', [AuthController::class, 'revokeDevice'])->name('api.auth.devices.revoke');
});
