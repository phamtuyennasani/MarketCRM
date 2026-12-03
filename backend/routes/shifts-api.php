<?php

use App\Http\Controllers\Api\V1\Shifts\BusinessPeriodsController;
use App\Http\Controllers\Api\V1\Shifts\ShiftsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active', 'auth.device'])->group(function (): void {
    Route::get('/business-periods', [BusinessPeriodsController::class, 'index'])->name('periods.index');
    Route::post('/business-periods', [BusinessPeriodsController::class, 'store'])->name('periods.store');
    Route::get('/business-periods/{period}', [BusinessPeriodsController::class, 'show'])->whereUuid('period')->name('periods.show');
    foreach (['activate', 'cancel', 'close'] as $operation) {
        Route::post('/business-periods/{period}/'.$operation, [BusinessPeriodsController::class, $operation])->whereUuid('period')->name('periods.'.$operation);
    }
    Route::post('/business-periods/{period}/sites/{siteId}/skip', [BusinessPeriodsController::class, 'skip'])->whereUuid(['period', 'siteId'])->name('periods.skip');
    Route::get('/shifts', [ShiftsController::class, 'index'])->name('shifts.index');
    Route::get('/shifts/current', [ShiftsController::class, 'current'])->name('shifts.current');
    Route::get('/shifts/opening-context', [ShiftsController::class, 'openingContext'])->name('shifts.opening-context');
    Route::post('/shifts/open', [ShiftsController::class, 'open'])->name('shifts.open');
    Route::get('/shifts/{shift}', [ShiftsController::class, 'show'])->whereUuid('shift')->name('shifts.show');
});
