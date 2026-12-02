<?php

use App\Livewire\Transfers;
use Illuminate\Support\Facades\Route;

Route::get('/transfers', Transfers\Index::class)->name('crm.transfers.index');
Route::get('/transfers/create', Transfers\Form::class)->name('crm.transfers.create');
Route::get('/transfers/{transfer}', Transfers\Show::class)->whereUuid('transfer')->name('crm.transfers.show');
Route::get('/transfers/{transfer}/edit', Transfers\Form::class)->whereUuid('transfer')->name('crm.transfers.edit');
Route::get('/transfers/{transfer}/dispatch', Transfers\DispatchForm::class)->whereUuid('transfer')->name('crm.transfers.dispatch');
Route::get('/transfers/{transfer}/receive', Transfers\ReceiveForm::class)->whereUuid('transfer')->name('crm.transfers.receive');
Route::get('/transfers/{transfer}/inspection', Transfers\InspectionForm::class)->whereUuid('transfer')->name('crm.transfers.inspection');
Route::get('/transfers/{transfer}/transit-waste', Transfers\TransitWasteForm::class)->whereUuid('transfer')->name('crm.transfers.transit-waste');
Route::get('/transfer-discrepancies', Transfers\Discrepancies\Index::class)->name('crm.transfer-discrepancies.index');
Route::get('/transfer-discrepancies/{discrepancy}', Transfers\Discrepancies\Show::class)->whereUuid('discrepancy')->name('crm.transfer-discrepancies.show');
