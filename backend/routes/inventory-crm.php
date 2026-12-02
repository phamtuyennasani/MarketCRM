<?php

use App\Livewire\Inventory\LotShow;
use App\Livewire\Inventory\Opening\Form;
use App\Livewire\Inventory\Opening\Index;
use App\Livewire\Inventory\Opening\Show;
use App\Livewire\Inventory\Stock\Index as StockIndex;
use App\Livewire\Inventory\Stock\Market;
use Illuminate\Support\Facades\Route;

Route::get('/opening-balances', Index::class)->name('crm.opening.index');
Route::get('/opening-balances/create', Form::class)->name('crm.opening.create');
Route::get('/opening-balances/{opening}/edit', Form::class)->whereUuid('opening')->name('crm.opening.edit');
Route::get('/opening-balances/{opening}', Show::class)->whereUuid('opening')->name('crm.opening.show');
Route::get('/stock', StockIndex::class)->name('crm.stock.index');
Route::get('/stock/market', Market::class)->name('crm.stock.market');
Route::get('/lots/{lot}', LotShow::class)->whereUuid('lot')->name('crm.lots.show');
