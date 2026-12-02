<?php

use App\Livewire\Sales\Create;
use App\Livewire\Sales\Index;
use App\Livewire\Sales\Show;
use Illuminate\Support\Facades\Route;

Route::get('/sales', Index::class)->name('crm.sales.index');
Route::get('/sales/create', Create::class)->name('crm.sales.create');
Route::get('/sales/{sale}', Show::class)->whereUuid('sale')->name('crm.sales.show');
