<?php

declare(strict_types=1);

use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\InventoryPageController;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Support\Facades\Route;

Route::middleware(HandleInertiaRequests::class)->group(function (): void {
    Route::middleware('guest:web')->group(function (): void {
        Route::get('/login', [AuthController::class, 'loginPage'])->name('login');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login.store');
        Route::get('/forgot-password', [AuthController::class, 'forgotPasswordPage'])->name('password.request');
        Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->middleware('throttle:5,1')->name('password.email');
        Route::get('/reset-password/{token}', [AuthController::class, 'resetPasswordPage'])->name('password.reset');
        Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:5,1')->name('password.update');
    });

    Route::middleware(['auth:web', 'active'])->group(function (): void {
        Route::get('/', [AuthController::class, 'welcome'])->name('home');
        Route::get('/crm/inventory', [InventoryPageController::class, 'index'])->name('crm.inventory');
        Route::get('/crm/inventory/data', [InventoryPageController::class, 'data'])->name('crm.inventory.data');
        Route::get('/crm/inventory/sites', [InventoryPageController::class, 'sites'])->name('crm.inventory.sites');
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    });
});
