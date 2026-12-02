<?php

use App\Http\Controllers\Api\V1\AttachmentController;
use App\Http\Controllers\Api\V1\Catalog\CustomersController;
use App\Http\Controllers\Api\V1\Catalog\ProductsController;
use App\Http\Controllers\Api\V1\Catalog\ReasonsController;
use App\Http\Controllers\Api\V1\Catalog\SuppliersController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active', 'auth.device'])->group(function (): void {
    foreach (['products' => ProductsController::class, 'suppliers' => SuppliersController::class, 'customers' => CustomersController::class, 'reasons' => ReasonsController::class] as $path => $controller) {
        Route::get('/'.$path, [$controller, 'index'])->name('catalog.'.$path.'.index');
        Route::post('/'.$path, [$controller, 'store'])->name('catalog.'.$path.'.store');
        Route::get('/'.$path.'/{id}', [$controller, 'show'])->whereUuid('id')->name('catalog.'.$path.'.show');
        Route::put('/'.$path.'/{id}', [$controller, 'update'])->whereUuid('id')->name('catalog.'.$path.'.update');
    }
    Route::post('/attachments', [AttachmentController::class, 'store'])->name('catalog.attachments.store');
    Route::get('/attachments/{attachment}', [AttachmentController::class, 'show'])->whereUuid('attachment')->name('catalog.attachments.show');
});
