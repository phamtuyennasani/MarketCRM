<?php

use App\Livewire\Returns;
use App\Livewire\Sales;
use Illuminate\Support\Facades\Route;

Route::get('/sales/{sale}/void', Sales\VoidForm::class)->whereUuid('sale')->name('crm.sales.void');
Route::get('/sales/{sale}/return', Returns\Form::class)->whereUuid('sale')->name('crm.sales.return');
Route::get('/sales/{sale}/price-correction', Sales\PriceCorrectionForm::class)->whereUuid('sale')->name('crm.sales.price-correction');
Route::get('/returns', Returns\Index::class)->name('crm.returns.index');
Route::get('/returns/{return}', Returns\Show::class)->whereUuid('return')->name('crm.returns.show');
Route::get('/sale-corrections', Sales\Corrections\Index::class)->name('crm.sale-corrections.index');
Route::get('/sale-corrections/{correction}', Sales\Corrections\Show::class)->whereUuid('correction')->name('crm.sale-corrections.show');
