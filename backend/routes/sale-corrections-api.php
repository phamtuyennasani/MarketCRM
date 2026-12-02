<?php

use App\Http\Controllers\Api\V1\Sales\SaleCorrectionsController;
use App\Http\Controllers\Api\V1\Sales\SaleReturnsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active', 'auth.device'])->group(function (): void {
    Route::post('/sales/{sale}/void', [SaleCorrectionsController::class, 'void'])->whereUuid('sale')->name('sales.void');
    Route::post('/sales/{sale}/returns/preview', [SaleReturnsController::class, 'preview'])->whereUuid('sale')->name('sales.returns.preview');
    Route::post('/sales/{sale}/returns', [SaleReturnsController::class, 'store'])->whereUuid('sale')->name('sales.returns.store');
    Route::get('/returns', [SaleReturnsController::class, 'index'])->name('sales.returns.index');
    Route::get('/returns/{return}', [SaleReturnsController::class, 'show'])->whereUuid('return')->name('sales.returns.show');
    Route::post('/sales/{sale}/price-corrections/preview', [SaleCorrectionsController::class, 'previewPrice'])->whereUuid('sale')->name('sales.price-corrections.preview');
    Route::post('/sales/{sale}/price-corrections', [SaleCorrectionsController::class, 'price'])->whereUuid('sale')->name('sales.price-corrections.store');
    Route::get('/sale-corrections', [SaleCorrectionsController::class, 'index'])->name('sales.corrections.index');
    Route::get('/sale-corrections/{correction}', [SaleCorrectionsController::class, 'show'])->whereUuid('correction')->name('sales.corrections.show');
});
