<?php

use App\Http\Controllers\Api\V1\Purchasing\ReceiptImagesController;
use App\Livewire\Purchasing\Plans\Form;
use App\Livewire\Purchasing\Plans\Index;
use App\Livewire\Purchasing\Plans\Show;
use App\Livewire\Purchasing\ReceiptShow;
use App\Livewire\Purchasing\ReceiptsIndex;
use App\Livewire\Purchasing\ReceiveForm;
use Illuminate\Support\Facades\Route;

Route::get('/purchase-plans', Index::class)->name('crm.purchase-plans.index');
Route::get('/purchase-plans/create', Form::class)->name('crm.purchase-plans.create');
Route::get('/purchase-plans/{plan}/edit', Form::class)->whereUuid('plan')->name('crm.purchase-plans.edit');
Route::get('/purchase-plans/{plan}', Show::class)->whereUuid('plan')->name('crm.purchase-plans.show');

Route::get('/receipt-images/{attachment}', [ReceiptImagesController::class, 'show'])->whereUuid('attachment')->name('crm.receipt-images.show');

Route::get('/purchase-plans/{plan}/receive', ReceiveForm::class)->whereUuid('plan')->name('crm.purchase-plans.receive');
Route::get('/goods-receipts', ReceiptsIndex::class)->name('crm.goods-receipts.index');
Route::get('/goods-receipts/{receipt}', ReceiptShow::class)->whereUuid('receipt')->name('crm.goods-receipts.show');
