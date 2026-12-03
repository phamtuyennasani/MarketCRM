<?php

use App\Http\Controllers\Api\V1\Payments\CashController;
use App\Http\Controllers\Api\V1\Payments\CustomerAccountsController;
use App\Http\Controllers\Api\V1\Payments\DebtCollectionsController;
use App\Http\Controllers\Api\V1\Payments\PaymentReceiptsController;
use Illuminate\Support\Facades\Route;

if (config('crm.schema_profile') === 'full') {
    Route::middleware(['auth:sanctum', 'active', 'auth.device'])->group(function (): void {
        Route::get('/customer-accounts', [CustomerAccountsController::class, 'index'])->name('payments.accounts.index');
        Route::get('/customer-accounts/{account}', [CustomerAccountsController::class, 'show'])->whereUuid('account')->name('payments.accounts.show');
        Route::get('/customers/{customer}/opening-receivable', [CustomerAccountsController::class, 'openingContext'])->whereUuid('customer')->name('payments.opening.context');
        Route::post('/opening-receivables', [CustomerAccountsController::class, 'postOpening'])->name('payments.opening.post');
        Route::post('/receivable-adjustments', [CustomerAccountsController::class, 'adjust'])->name('payments.adjustments.post');
        Route::get('/cash-sources', [CashController::class, 'sources'])->name('payments.cash-sources.index');
        Route::post('/cash-sources', [CashController::class, 'confirmSource'])->name('payments.cash-sources.confirm');
        Route::get('/cash-sources/{source}', [CashController::class, 'source'])->whereUuid('source')->name('payments.cash-sources.show');
        Route::get('/cash-sessions', [CashController::class, 'sessions'])->name('payments.cash-sessions.index');
        Route::get('/cash-sessions/{session}', [CashController::class, 'session'])->whereUuid('session')->name('payments.cash-sessions.show');
        Route::post('/cash-sessions/fund', [CashController::class, 'fund'])->name('payments.cash-sessions.fund');
        Route::post('/debt-collections/preview', [DebtCollectionsController::class, 'preview'])->name('payments.debt-collections.preview');
        Route::post('/debt-collections', [DebtCollectionsController::class, 'store'])->name('payments.debt-collections.post');
        Route::get('/payment-receipts', [PaymentReceiptsController::class, 'index'])->name('payments.receipts.index');
        Route::get('/payment-receipts/{receipt}', [PaymentReceiptsController::class, 'show'])->whereUuid('receipt')->name('payments.receipts.show');
    });
}
