<?php

use App\Http\Controllers\Api\V1\Purchasing\GoodsReceiptsController;
use App\Http\Controllers\Api\V1\Purchasing\PurchasePlansController;
use App\Http\Controllers\Api\V1\Purchasing\ReceiptImagesController;
use App\Http\Controllers\Api\V1\RequestResultsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active', 'auth.device'])->group(function (): void {
    Route::get('/request-results', [RequestResultsController::class, 'show'])->name('purchasing.request-results.show');
    Route::post('/receipt-images', [ReceiptImagesController::class, 'store'])->name('purchasing.receipt-images.store');
    Route::get('/receipt-images/{attachment}', [ReceiptImagesController::class, 'show'])->whereUuid('attachment')->name('purchasing.receipt-images.show');
    Route::get('/purchase-plans', [PurchasePlansController::class, 'index'])->name('purchasing.plans.index');
    Route::post('/purchase-plans', [PurchasePlansController::class, 'store'])->name('purchasing.plans.store');
    Route::get('/purchase-plans/{plan}', [PurchasePlansController::class, 'show'])->whereUuid('plan')->name('purchasing.plans.show');
    Route::put('/purchase-plans/{plan}', [PurchasePlansController::class, 'update'])->whereUuid('plan')->name('purchasing.plans.update');
    foreach (['send', 'cancel', 'close-short', 'copy'] as $action) {
        Route::post('/purchase-plans/{plan}/'.$action, [PurchasePlansController::class, $action === 'close-short' ? 'closeShort' : $action])->whereUuid('plan')->name('purchasing.plans.'.$action);
    }
    Route::post('/purchase-plans/{plan}/receive', [GoodsReceiptsController::class, 'store'])->whereUuid('plan')->name('purchasing.receipts.store');
    Route::get('/goods-receipts', [GoodsReceiptsController::class, 'index'])->name('purchasing.receipts.index');
    Route::get('/goods-receipts/{receipt}', [GoodsReceiptsController::class, 'show'])->whereUuid('receipt')->name('purchasing.receipts.show');
});
