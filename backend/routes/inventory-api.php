<?php

use App\Http\Controllers\Api\V1\Inventory\InventoryController;
use App\Http\Controllers\Api\V1\Inventory\OpeningBalancesController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active', 'auth.device'])->group(function (): void {
    Route::get('/opening-balances', [OpeningBalancesController::class, 'index'])->name('inventory.opening.index');
    Route::post('/opening-balances', [OpeningBalancesController::class, 'store'])->name('inventory.opening.store');
    Route::get('/opening-balances/{opening}', [OpeningBalancesController::class, 'show'])->whereUuid('opening')->name('inventory.opening.show');
    Route::put('/opening-balances/{opening}', [OpeningBalancesController::class, 'update'])->whereUuid('opening')->name('inventory.opening.update');
    Route::post('/opening-balances/{opening}/post', [OpeningBalancesController::class, 'post'])->whereUuid('opening')->name('inventory.opening.post');
    foreach (['balances', 'availability', 'movements', 'market'] as $action) {
        Route::get('/inventory/'.$action, [InventoryController::class, $action])->name('inventory.'.$action);
    }
    Route::get('/lots/{lot}', [InventoryController::class, 'lot'])->whereUuid('lot')->name('inventory.lots.show');
    Route::get('/lots/{lot}/sale-prices', [InventoryController::class, 'lotSalePrices'])->whereUuid('lot')->name('inventory.lot-sale-prices.show');
    Route::get('/stock-adjustments', [InventoryController::class, 'stockAdjustments'])->name('inventory.adjustments.index');
    Route::get('/stock-adjustments/{adjustment}', [InventoryController::class, 'stockAdjustment'])->whereUuid('adjustment')->name('inventory.adjustments.show');
});
