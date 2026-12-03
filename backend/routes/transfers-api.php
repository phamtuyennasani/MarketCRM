<?php

use App\Http\Controllers\Api\V1\Transfers\TransferCompensationsController;
use App\Http\Controllers\Api\V1\Transfers\TransferDiscrepanciesController;
use App\Http\Controllers\Api\V1\Transfers\TransferReturnsController;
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
    Route::post('/transfers/{transfer}/resolutions', [TransferReturnsController::class, 'store'])->whereUuid('transfer')->name('transfers.returns.store');
    Route::get('/transfers/{transfer}/resolutions/{resolution}', [TransferReturnsController::class, 'show'])->whereUuid(['transfer', 'resolution'])->name('transfers.returns.show');
    Route::post('/transfers/{transfer}/resolutions/{resolution}/receipts', [TransferReturnsController::class, 'receive'])->whereUuid(['transfer', 'resolution'])->name('transfers.returns.receive');
    Route::post('/transfers/{transfer}/resolutions/{resolution}/confirm-remainder', [TransferReturnsController::class, 'confirm'])->whereUuid(['transfer', 'resolution'])->name('transfers.returns.confirm');
    Route::post('/transfers/{transfer}/resolutions/{resolution}/close-remainder', [TransferReturnsController::class, 'close'])->whereUuid(['transfer', 'resolution'])->name('transfers.returns.close');
    Route::get('/transfers/{transfer}/compensation-options', [TransferCompensationsController::class, 'options'])->whereUuid('transfer')->name('transfers.compensations.options');
    Route::post('/transfers/{transfer}/compensations', [TransferCompensationsController::class, 'store'])->whereUuid('transfer')->name('transfers.compensations.store');
    Route::get('/transfers/{transfer}/compensations/{compensation}', [TransferCompensationsController::class, 'show'])->whereUuid(['transfer', 'compensation'])->name('transfers.compensations.show');
    Route::get('/transfers/{transfer}/compensations/{compensation}/postings/{posting}', [TransferCompensationsController::class, 'posting'])->whereUuid(['transfer', 'compensation', 'posting'])->name('transfers.compensations.posting');
    Route::post('/transfers/{transfer}/compensations/{compensation}/confirm', [TransferCompensationsController::class, 'confirm'])->whereUuid(['transfer', 'compensation'])->name('transfers.compensations.confirm');
    Route::post('/transfers/{transfer}/compensations/{compensation}/preview', [TransferCompensationsController::class, 'preview'])->whereUuid(['transfer', 'compensation'])->name('transfers.compensations.preview');
    Route::post('/transfers/{transfer}/compensations/{compensation}/resolve', [TransferCompensationsController::class, 'resolve'])->whereUuid(['transfer', 'compensation'])->name('transfers.compensations.resolve');
    Route::post('/transfers/{transfer}/compensations/{compensation}/cancel', [TransferCompensationsController::class, 'cancel'])->whereUuid(['transfer', 'compensation'])->name('transfers.compensations.cancel');
    Route::get('/transfer-discrepancies', [TransferDiscrepanciesController::class, 'index'])->name('transfers.discrepancies.index');
    Route::get('/transfer-discrepancies/{discrepancy}', [TransferDiscrepanciesController::class, 'show'])->whereUuid('discrepancy')->name('transfers.discrepancies.show');
});
