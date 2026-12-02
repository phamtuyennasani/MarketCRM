<?php

use App\Http\Controllers\Api\V1\Inventory\InventoryImagesController;
use App\Modules\Inventory\Attachments\InventoryAttachments;
use Illuminate\Support\Facades\Route;

foreach ([InventoryAttachments::WASTE_IMAGE, InventoryAttachments::STOCK_COUNT_IMAGE, InventoryAttachments::STOCK_CONDITION_IMAGE] as $purpose) {
    $segment = InventoryAttachments::type($purpose)['segment'];
    Route::get('/'.$segment.'/{attachment}', [InventoryImagesController::class, 'show'])->whereUuid('attachment')->defaults('inventory_image_purpose', $purpose)->name('crm.'.$segment.'.show');
}
