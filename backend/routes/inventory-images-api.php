<?php

use App\Http\Controllers\Api\V1\Inventory\InventoryImagesController;
use App\Modules\Inventory\Attachments\InventoryAttachments;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active', 'auth.device'])->group(function (): void {
    foreach ([InventoryAttachments::WASTE_IMAGE, InventoryAttachments::STOCK_COUNT_IMAGE, InventoryAttachments::STOCK_CONDITION_IMAGE] as $purpose) {
        $segment = InventoryAttachments::type($purpose)['segment'];
        Route::post('/'.$segment, [InventoryImagesController::class, 'store'])->defaults('inventory_image_purpose', $purpose)->name('inventory.'.$segment.'.store');
        Route::get('/'.$segment.'/{attachment}', [InventoryImagesController::class, 'show'])->whereUuid('attachment')->defaults('inventory_image_purpose', $purpose)->name('inventory.'.$segment.'.show');
    }
});
