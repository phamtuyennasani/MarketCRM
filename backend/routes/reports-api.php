<?php

use App\Http\Controllers\Api\V1\Inventory\LotCostsController;
use App\Http\Controllers\Api\V1\Reports\ReportsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active', 'auth.device'])->group(function (): void {
    Route::get('/lot-costs', [LotCostsController::class, 'index'])->name('inventory.lot-costs.index');
    Route::post('/lot-costs/bulk', [LotCostsController::class, 'bulk'])->name('inventory.lot-costs.bulk');
    Route::get('/lots/{lot}/costs', [LotCostsController::class, 'show'])->whereUuid('lot')->name('inventory.lot-costs.show');
    Route::post('/lots/{lot}/costs', [LotCostsController::class, 'store'])->whereUuid('lot')->name('inventory.lot-costs.store');
    Route::get('/reports/{kind}', [ReportsController::class, 'show'])->whereIn('kind', ['dashboard', 'sales', 'stock', 'costs', 'waste', 'transfers'])->name('reports.show');
    Route::post('/reports/{kind}/exports', [ReportsController::class, 'export'])->whereIn('kind', ['dashboard', 'sales', 'stock', 'costs', 'waste', 'transfers'])->name('reports.exports.store');
    Route::get('/report-exports/{export}', [ReportsController::class, 'download'])->whereUuid('export')->name('reports.exports.download');
});
