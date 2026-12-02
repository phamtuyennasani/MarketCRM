<?php

use App\Http\Controllers\Api\V1\Sales\SaleReturnImagesController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active', 'auth.device'])->group(function (): void {
    Route::post('/sale-return-images', [SaleReturnImagesController::class, 'store'])->name('sales.sale-return-images.store');
    Route::get('/sale-return-images/{attachment}', [SaleReturnImagesController::class, 'show'])->whereUuid('attachment')->name('sales.sale-return-images.show');
});
