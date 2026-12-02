<?php

use App\Http\Controllers\Api\V1\Transfers\TransferDiscrepanciesController;
use App\Http\Controllers\Api\V1\Transfers\TransfersController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active', 'auth.device'])->group(function (): void {
    Route::get('/transfer-options', [TransfersController::class, 'options'])->name('transfers.options');
    Route::get('/transfers', [TransfersController::class, 'index'])->name('transfers.index');
    Route::post('/transfers', [TransfersController::class, 'store'])->name('transfers.store');
    Route::get('/transfers/{transfer}', [TransfersController::class, 'show'])->whereUuid('transfer')->name('transfers.show');
    Route::patch('/transfers/{transfer}', [TransfersController::class, 'update'])->whereUuid('transfer')->name('transfers.update');
    Route::post('/transfers/{transfer}/cancel', [TransfersController::class, 'cancel'])->whereUuid('transfer')->name('transfers.cancel');
    Route::post('/transfers/{transfer}/dispatch/preview', [TransfersController::class, 'previewDispatch'])->whereUuid('transfer')->name('transfers.dispatch.preview');
    Route::post('/transfers/{transfer}/dispatch', [TransfersController::class, 'dispatch'])->whereUuid('transfer')->name('transfers.dispatch');
    Route::post('/transfers/{transfer}/receipts/preview', [TransfersController::class, 'previewReceipt'])->whereUuid('transfer')->name('transfers.receipts.preview');
    Route::post('/transfers/{transfer}/receipts', [TransfersController::class, 'receive'])->whereUuid('transfer')->name('transfers.receipts.store');
    Route::post('/transfers/{transfer}/inspections', [TransfersController::class, 'inspection'])->whereUuid('transfer')->name('transfers.inspections.store');
    Route::post('/transfers/{transfer}/transit-wastes/preview', [TransfersController::class, 'previewWaste'])->whereUuid('transfer')->name('transfers.transit-wastes.preview');
    Route::post('/transfers/{transfer}/transit-wastes', [TransfersController::class, 'waste'])->whereUuid('transfer')->name('transfers.transit-wastes.store');
    Route::get('/transfer-discrepancies', [TransferDiscrepanciesController::class, 'index'])->name('transfers.discrepancies.index');
    Route::get('/transfer-discrepancies/{discrepancy}', [TransferDiscrepanciesController::class, 'show'])->whereUuid('discrepancy')->name('transfers.discrepancies.show');
});
