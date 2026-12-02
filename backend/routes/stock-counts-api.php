<?php

use App\Http\Controllers\Api\V1\Inventory\ConditionChangesController;
use App\Http\Controllers\Api\V1\Inventory\StockCountsController;
use App\Http\Controllers\Api\V1\Inventory\WasteDocumentsController;
use App\Http\Controllers\Api\V1\Shifts\ShiftCloseController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active', 'auth.device'])->group(function (): void {
    Route::get('/inventory/condition-changes', [ConditionChangesController::class, 'index'])->name('inventory.condition-changes.index');
    Route::post('/inventory/condition-changes', [ConditionChangesController::class, 'store'])->name('inventory.condition-changes.store');
    Route::get('/inventory/condition-changes/{document}', [ConditionChangesController::class, 'show'])->whereUuid('document')->name('inventory.condition-changes.show');
    Route::get('/waste-documents', [WasteDocumentsController::class, 'index'])->name('inventory.waste.index');
    Route::post('/waste-documents', [WasteDocumentsController::class, 'store'])->name('inventory.waste.store');
    Route::get('/waste-documents/{document}', [WasteDocumentsController::class, 'show'])->whereUuid('document')->name('inventory.waste.show');
    Route::post('/shifts/{shift}/counts', [StockCountsController::class, 'begin'])->whereUuid('shift')->name('inventory.stock-counts.begin');
    Route::get('/stock-counts', [StockCountsController::class, 'index'])->name('inventory.stock-counts.index');
    Route::get('/stock-counts/{count}', [StockCountsController::class, 'show'])->whereUuid('count')->name('inventory.stock-counts.show');
    Route::patch('/stock-counts/{count}', [StockCountsController::class, 'update'])->whereUuid('count')->name('inventory.stock-counts.update');
    foreach (['submit' => 'submit', 'approve' => 'approve', 'return' => 'returnToDraft', 'cancel' => 'cancel'] as $path => $method) {
        Route::post('/stock-counts/{count}/'.$path, [StockCountsController::class, $method])->whereUuid('count')->name('inventory.stock-counts.'.$path);
    }
    Route::post('/shifts/{shift}/close', [ShiftCloseController::class, 'store'])->whereUuid('shift')->name('inventory.shifts.close');
    Route::get('/shifts/{shift}/close-report', [ShiftCloseController::class, 'show'])->whereUuid('shift')->name('inventory.shifts.close-report');
});
