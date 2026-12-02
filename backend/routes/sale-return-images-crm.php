<?php

use App\Http\Controllers\Api\V1\Sales\SaleReturnImagesController;
use Illuminate\Support\Facades\Route;

Route::get('/sale-return-images/{attachment}', [SaleReturnImagesController::class, 'show'])->whereUuid('attachment')->name('crm.sale-return-images.show');
