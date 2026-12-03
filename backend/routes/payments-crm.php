<?php

use App\Livewire\CashSessions;
use App\Livewire\OpeningReceivables;
use Illuminate\Support\Facades\Route;

if (config('crm.schema_profile') === 'full') {
    Route::get('/opening-receivables', OpeningReceivables\Index::class)->name('crm.opening-receivables.index');
    Route::get('/opening-receivables/{customer}', OpeningReceivables\Form::class)->whereUuid('customer')->name('crm.opening-receivables.form');
    Route::get('/customer-accounts', OpeningReceivables\Index::class)->name('crm.customer-accounts.index');
    Route::get('/customer-accounts/{account}', OpeningReceivables\Show::class)->whereUuid('account')->name('crm.customer-accounts.show');
    Route::get('/cash-sources', CashSessions\Sources::class)->name('crm.cash-sources.index');
    Route::get('/cash-sessions', CashSessions\Index::class)->name('crm.cash-sessions.index');
    Route::get('/cash-sessions/{session}', CashSessions\Show::class)->whereUuid('session')->name('crm.cash-sessions.show');
}
