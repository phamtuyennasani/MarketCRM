<?php

use App\Livewire\TransferResolutions;
use App\Livewire\TransferResolutions\Compensations;
use App\Livewire\Transfers;
use Illuminate\Support\Facades\Route;

Route::get('/transfers', Transfers\Index::class)->name('crm.transfers.index');
Route::get('/transfers/create', Transfers\Form::class)->name('crm.transfers.create');
Route::get('/transfers/{transfer}', Transfers\Show::class)->whereUuid('transfer')->name('crm.transfers.show');
Route::get('/transfers/{transfer}/edit', Transfers\Form::class)->whereUuid('transfer')->name('crm.transfers.edit');
Route::get('/transfers/{transfer}/dispatch', Transfers\DispatchForm::class)->whereUuid('transfer')->name('crm.transfers.dispatch');
Route::get('/transfers/{transfer}/receive', Transfers\ReceiveForm::class)->whereUuid('transfer')->name('crm.transfers.receive');
Route::get('/transfers/{transfer}/return', TransferResolutions\ReturnForm::class)->whereUuid('transfer')->name('crm.transfers.returns.create');
Route::get('/transfers/{transfer}/returns/{resolution}', TransferResolutions\Show::class)->whereUuid(['transfer', 'resolution'])->name('crm.transfers.returns.show');
Route::get('/transfers/{transfer}/returns/{resolution}/receive', TransferResolutions\ReceiveForm::class)->whereUuid(['transfer', 'resolution'])->name('crm.transfers.returns.receive');
Route::get('/transfers/{transfer}/returns/{resolution}/confirm-remainder', TransferResolutions\ConfirmForm::class)->whereUuid(['transfer', 'resolution'])->name('crm.transfers.returns.confirm');
Route::get('/transfers/{transfer}/returns/{resolution}/close-remainder', TransferResolutions\CloseForm::class)->whereUuid(['transfer', 'resolution'])->name('crm.transfers.returns.close');
Route::get('/transfers/{transfer}/compensations/create', Compensations\Form::class)->whereUuid('transfer')->name('crm.transfers.compensations.create');
Route::get('/transfers/{transfer}/compensations/{compensation}', Compensations\Show::class)->whereUuid(['transfer', 'compensation'])->name('crm.transfers.compensations.show');
Route::get('/transfers/{transfer}/compensations/{compensation}/confirm', Compensations\ConfirmForm::class)->whereUuid(['transfer', 'compensation'])->name('crm.transfers.compensations.confirm');
Route::get('/transfers/{transfer}/compensations/{compensation}/apply', Compensations\ApplyForm::class)->whereUuid(['transfer', 'compensation'])->name('crm.transfers.compensations.apply');
Route::get('/transfers/{transfer}/compensations/{compensation}/cancel', Compensations\CancelForm::class)->whereUuid(['transfer', 'compensation'])->name('crm.transfers.compensations.cancel');
Route::get('/transfers/{transfer}/compensations/{compensation}/postings/{posting}', Compensations\PostingShow::class)->whereUuid(['transfer', 'compensation', 'posting'])->name('crm.transfers.compensations.posting');
Route::get('/transfers/{transfer}/inspection', Transfers\InspectionForm::class)->whereUuid('transfer')->name('crm.transfers.inspection');
Route::get('/transfers/{transfer}/transit-waste', Transfers\TransitWasteForm::class)->whereUuid('transfer')->name('crm.transfers.transit-waste');
Route::get('/transfer-discrepancies', Transfers\Discrepancies\Index::class)->name('crm.transfer-discrepancies.index');
Route::get('/transfer-discrepancies/{discrepancy}', Transfers\Discrepancies\Show::class)->whereUuid('discrepancy')->name('crm.transfer-discrepancies.show');
