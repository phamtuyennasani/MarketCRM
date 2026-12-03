<?php

use App\Livewire\CashSessions;
use App\Livewire\OpeningReceivables;
use App\Livewire\DebtCollections;
use App\Livewire\PaymentReceipts;
use Illuminate\Support\Facades\Route;

if (config('crm.schema_profile') === 'full') {
    Route::get('/debt-collections/create', DebtCollections\Form::class)->name('crm.debt-collections.create');
    Route::get('/payment-receipts', PaymentReceipts\Index::class)->name('crm.payment-receipts.index');
    Route::get('/payment-receipts/{receipt}', PaymentReceipts\Show::class)->whereUuid('receipt')->name('crm.payment-receipts.show');
    Route::get('/opening-receivables', OpeningReceivables\Index::class)->name('crm.opening-receivables.index');
    Route::get('/opening-receivables/{customer}', OpeningReceivables\Form::class)->whereUuid('customer')->name('crm.opening-receivables.form');
    Route::get('/customer-accounts', OpeningReceivables\Index::class)->name('crm.customer-accounts.index');
    Route::get('/customer-accounts/{account}', OpeningReceivables\Show::class)->whereUuid('account')->name('crm.customer-accounts.show');
    Route::get('/cash-sources', CashSessions\Sources::class)->name('crm.cash-sources.index');
    Route::get('/cash-sessions', CashSessions\Index::class)->name('crm.cash-sessions.index');
    Route::get('/cash-sessions/{session}', CashSessions\Show::class)->whereUuid('session')->name('crm.cash-sessions.show');
}
