<?php

use App\Http\Controllers\Api\V1\Sales\SalesController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active', 'auth.device'])->group(function (): void {
    Route::get('/sales', [SalesController::class, 'index'])->name('sales.index');
    Route::get('/sales/{sale}', [SalesController::class, 'show'])->whereUuid('sale')->name('sales.show');
    Route::post('/sales/preview', [SalesController::class, 'preview'])->name('sales.preview');
    Route::post('/sales', [SalesController::class, 'store'])->name('sales.store');
});
