<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AttachmentController;
use App\Http\Controllers\Api\V1\Inventory\InventoryImagesController;
use App\Http\Controllers\Api\V1\Purchasing\ReceiptImagesController;
use App\Http\Controllers\Api\V1\Sales\SaleReturnImagesController;
use App\Http\Controllers\Office\V1\AuthController;
use App\Http\Controllers\Office\V1\CatalogController;
use App\Http\Controllers\Office\V1\IdentityController;
use App\Http\Controllers\Office\V1\InventoryController;
use App\Http\Controllers\Office\V1\NotificationsController;
use App\Http\Controllers\Office\V1\OperationsController;
use App\Http\Controllers\Office\V1\PurchasingController;
use App\Http\Controllers\Office\V1\ReportsController;
use App\Http\Controllers\Office\V1\SalesReturnsController;
use App\Modules\Inventory\Attachments\InventoryAttachments;
use App\Modules\Reporting\Financial\Data\FinancialReportKinds;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Office CRM SPA REST API (/api/office/v1/*)
|--------------------------------------------------------------------------
| Authenticated via Sanctum SPA Cookie + CSRF (web guard session).
| Strictly separated from Flutter mobile /api/v1/* (PAT + AuthDevice).
| Exposes office management, multi-site reads, approvals, and Admin
| inventory/purchasing operations; omits all POS/field write actions.
*/

Route::get('/health', fn () => response()->json(['status' => 'ok', 'channel' => 'office']))->name('health');

Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('auth.login');

Route::middleware(['auth:web', 'active'])->group(function (): void {
    // Auth & command recovery
    Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
    Route::get('/auth/me', [AuthController::class, 'me'])->name('auth.me');
    Route::put('/auth/password', [AuthController::class, 'updatePassword'])->name('auth.password');
    Route::get('/request-results', [AuthController::class, 'requestResult'])->name('request-results.show');

    // Identity administration (sites, single-site staff + history, roles, permissions)
    Route::get('/sites', [IdentityController::class, 'sites'])->name('identity.sites.index');
    Route::post('/sites', [IdentityController::class, 'storeSite'])->name('identity.sites.store');
    Route::get('/sites/{site}', [IdentityController::class, 'site'])->whereUuid('site')->name('identity.sites.show');
    Route::put('/sites/{site}', [IdentityController::class, 'updateSite'])->whereUuid('site')->name('identity.sites.update');

    Route::get('/users', [IdentityController::class, 'users'])->name('identity.users.index');
    Route::post('/users', [IdentityController::class, 'storeUser'])->name('identity.users.store');
    Route::get('/users/{user}', [IdentityController::class, 'user'])->whereUuid('user')->name('identity.users.show');
    Route::put('/users/{user}', [IdentityController::class, 'updateUser'])->whereUuid('user')->name('identity.users.update');

    Route::get('/roles', [IdentityController::class, 'roles'])->name('identity.roles.index');
    Route::post('/roles', [IdentityController::class, 'storeRole'])->name('identity.roles.store');
    Route::get('/roles/{role}', [IdentityController::class, 'role'])->whereUuid('role')->name('identity.roles.show');
    Route::put('/roles/{role}', [IdentityController::class, 'updateRole'])->whereUuid('role')->name('identity.roles.update');

    Route::get('/permissions', [IdentityController::class, 'permissions'])->name('identity.permissions.index');

    // Catalog & cross-site wholesale customer profile
    foreach (['products', 'suppliers', 'customers', 'reasons'] as $kind) {
        Route::get('/'.$kind, [CatalogController::class, 'index'])->defaults('kind', $kind)->name('catalog.'.$kind.'.index');
        Route::post('/'.$kind, [CatalogController::class, 'store'])->defaults('kind', $kind)->name('catalog.'.$kind.'.store');
        Route::get('/'.$kind.'/{id}', [CatalogController::class, 'show'])->whereUuid('id')->defaults('kind', $kind)->name('catalog.'.$kind.'.show');
        Route::put('/'.$kind.'/{id}', [CatalogController::class, 'update'])->whereUuid('id')->defaults('kind', $kind)->name('catalog.'.$kind.'.update');
    }
    Route::get('/customers/{customer}/profile', [CatalogController::class, 'customerProfile'])->whereUuid('customer')->name('catalog.customers.profile');
    Route::post('/attachments', [AttachmentController::class, 'store'])->name('catalog.attachments.store');
    Route::get('/attachments/{attachment}', [AttachmentController::class, 'show'])->whereUuid('attachment')->name('catalog.attachments.show');

    // Inventory: grouped stock, lots, movements, opening balances, costs, suggested sale prices, Admin adjustments
    Route::get('/inventory/products', [InventoryController::class, 'products'])->name('inventory.products');
    Route::get('/inventory/balances', [InventoryController::class, 'balances'])->name('inventory.balances');
    Route::get('/inventory/movements', [InventoryController::class, 'movements'])->name('inventory.movements');
    Route::get('/inventory/market', [InventoryController::class, 'market'])->name('inventory.market');
    Route::get('/lots/{lot}', [InventoryController::class, 'lot'])->whereUuid('lot')->name('inventory.lots.show');

    Route::get('/opening-balances', [InventoryController::class, 'openings'])->name('inventory.opening.index');
    Route::post('/opening-balances', [InventoryController::class, 'storeOpening'])->name('inventory.opening.store');
    Route::get('/opening-balances/{opening}', [InventoryController::class, 'opening'])->whereUuid('opening')->name('inventory.opening.show');
    Route::put('/opening-balances/{opening}', [InventoryController::class, 'updateOpening'])->whereUuid('opening')->name('inventory.opening.update');
    Route::post('/opening-balances/{opening}/post', [InventoryController::class, 'postOpening'])->whereUuid('opening')->name('inventory.opening.post');

    Route::get('/lot-costs', [InventoryController::class, 'lotCosts'])->name('inventory.lot-costs.index');
    Route::post('/lot-costs/bulk', [InventoryController::class, 'bulkLotCosts'])->name('inventory.lot-costs.bulk');
    Route::get('/lots/{lot}/costs', [InventoryController::class, 'lotCost'])->whereUuid('lot')->name('inventory.lot-costs.show');
    Route::post('/lots/{lot}/costs', [InventoryController::class, 'storeLotCost'])->whereUuid('lot')->name('inventory.lot-costs.store');

    Route::get('/lots/{lot}/sale-prices', [InventoryController::class, 'lotSalePrices'])->whereUuid('lot')->name('inventory.lot-sale-prices.show');
    Route::post('/lots/{lot}/sale-prices', [InventoryController::class, 'storeLotSalePrice'])->whereUuid('lot')->name('inventory.lot-sale-prices.store');

    Route::get('/stock-adjustments', [InventoryController::class, 'adjustments'])->name('inventory.adjustments.index');
    Route::post('/stock-adjustments', [InventoryController::class, 'storeAdjustment'])->name('inventory.adjustments.store');
    Route::get('/stock-adjustments/{adjustment}', [InventoryController::class, 'adjustment'])->whereUuid('adjustment')->name('inventory.adjustments.show');

    Route::get('/waste-documents', [InventoryController::class, 'wasteDocuments'])->name('inventory.waste.index');
    Route::get('/waste-documents/{document}', [InventoryController::class, 'wasteDocument'])->whereUuid('document')->name('inventory.waste.show');
    Route::get('/inventory/condition-changes', [InventoryController::class, 'conditionChanges'])->name('inventory.condition-changes.index');
    Route::get('/inventory/condition-changes/{document}', [InventoryController::class, 'conditionChange'])->whereUuid('document')->name('inventory.condition-changes.show');
    foreach ([InventoryAttachments::WASTE_IMAGE, InventoryAttachments::STOCK_COUNT_IMAGE, InventoryAttachments::STOCK_CONDITION_IMAGE] as $purpose) {
        $segment = InventoryAttachments::type($purpose)['segment'];
        Route::get('/'.$segment.'/{attachment}', [InventoryImagesController::class, 'show'])
            ->whereUuid('attachment')
            ->defaults('inventory_image_purpose', $purpose)
            ->name('inventory.'.$segment.'.show');
    }

    // Purchasing: plans + Admin direct goods receipt & plan confirmation
    Route::get('/purchase-plans', [PurchasingController::class, 'plans'])->name('purchasing.plans.index');
    Route::post('/purchase-plans', [PurchasingController::class, 'storePlan'])->name('purchasing.plans.store');
    Route::get('/purchase-plans/{plan}', [PurchasingController::class, 'plan'])->whereUuid('plan')->name('purchasing.plans.show');
    Route::put('/purchase-plans/{plan}', [PurchasingController::class, 'updatePlan'])->whereUuid('plan')->name('purchasing.plans.update');
    Route::post('/purchase-plans/{plan}/send', [PurchasingController::class, 'sendPlan'])->whereUuid('plan')->name('purchasing.plans.send');
    Route::post('/purchase-plans/{plan}/cancel', [PurchasingController::class, 'cancelPlan'])->whereUuid('plan')->name('purchasing.plans.cancel');
    Route::post('/purchase-plans/{plan}/close-short', [PurchasingController::class, 'closeShortPlan'])->whereUuid('plan')->name('purchasing.plans.close-short');
    Route::post('/purchase-plans/{plan}/copy', [PurchasingController::class, 'copyPlan'])->whereUuid('plan')->name('purchasing.plans.copy');
    Route::post('/purchase-plans/{plan}/receive', [PurchasingController::class, 'receivePlan'])->whereUuid('plan')->name('purchasing.plans.receive');

    Route::post('/goods-receipts/direct', [PurchasingController::class, 'directReceipt'])->name('purchasing.receipts.direct');
    Route::get('/goods-receipts', [PurchasingController::class, 'receipts'])->name('purchasing.receipts.index');
    Route::get('/goods-receipts/{receipt}', [PurchasingController::class, 'receipt'])->whereUuid('receipt')->name('purchasing.receipts.show');
    Route::get('/receipt-images/{attachment}', [ReceiptImagesController::class, 'show'])->whereUuid('attachment')->name('purchasing.receipt-images.show');

    // Sales & Returns (read-only sales/returns + debt-first audit + admin void/price correction + legacy approval)
    Route::get('/sales', [SalesReturnsController::class, 'sales'])->name('sales.index');
    Route::get('/sales/{sale}', [SalesReturnsController::class, 'sale'])->whereUuid('sale')->name('sales.show');
    Route::post('/sales/{sale}/void', [SalesReturnsController::class, 'voidSale'])->whereUuid('sale')->name('sales.void');
    Route::post('/sales/{sale}/price-corrections/preview', [SalesReturnsController::class, 'previewPriceCorrection'])->whereUuid('sale')->name('sales.price-corrections.preview');
    Route::post('/sales/{sale}/price-corrections', [SalesReturnsController::class, 'storePriceCorrection'])->whereUuid('sale')->name('sales.price-corrections.store');

    Route::get('/returns', [SalesReturnsController::class, 'returns'])->name('sales.returns.index');
    Route::get('/returns/{return}', [SalesReturnsController::class, 'showReturn'])->whereUuid('return')->name('sales.returns.show');
    Route::get('/sale-return-images/{attachment}', [SaleReturnImagesController::class, 'show'])->whereUuid('attachment')->name('sales.return-images.show');
    Route::get('/sale-corrections', [SalesReturnsController::class, 'corrections'])->name('sales.corrections.index');
    Route::get('/sale-corrections/{correction}', [SalesReturnsController::class, 'showCorrection'])->whereUuid('correction')->name('sales.corrections.show');

    Route::get('/return-financial-resolutions', [SalesReturnsController::class, 'resolutions'])->name('refunds.resolutions.index');
    Route::get('/return-financial-resolutions/{resolution}', [SalesReturnsController::class, 'resolution'])->whereUuid('resolution')->name('refunds.resolutions.show');
    Route::get('/sale-returns/{return}/financial-resolution', [SalesReturnsController::class, 'returnRegistrationContext'])->whereUuid('return')->name('refunds.resolutions.return-context');
    Route::post('/sale-returns/{return}/financial-resolution', [SalesReturnsController::class, 'registerReturn'])->whereUuid('return')->name('refunds.resolutions.return-register');
    Route::get('/sale-corrections/{correction}/financial-resolution', [SalesReturnsController::class, 'voidRegistrationContext'])->whereUuid('correction')->name('refunds.resolutions.void-context');
    Route::post('/sale-corrections/{correction}/financial-resolution', [SalesReturnsController::class, 'registerVoid'])->whereUuid('correction')->name('refunds.resolutions.void-register');
    Route::post('/return-financial-resolutions/{resolution}/approval-preview', [SalesReturnsController::class, 'previewResolutionApproval'])->whereUuid('resolution')->name('refunds.resolutions.approval-preview');
    Route::post('/return-financial-resolutions/{resolution}/approve', [SalesReturnsController::class, 'approveResolution'])->whereUuid('resolution')->name('refunds.resolutions.approve');

    Route::get('/refund-obligations', [SalesReturnsController::class, 'obligations'])->name('refunds.obligations.index');
    Route::get('/refund-obligations/{obligation}', [SalesReturnsController::class, 'obligation'])->whereUuid('obligation')->name('refunds.obligations.show');
    Route::get('/refund-obligations/{obligation}/payout-intents/{intent}', [SalesReturnsController::class, 'payoutIntent'])->whereUuid(['obligation', 'intent'])->name('refunds.payout-intents.show');

    // Business Periods, Shifts, Stock Count Approvals
    Route::get('/business-periods', [OperationsController::class, 'periods'])->name('periods.index');
    Route::post('/business-periods', [OperationsController::class, 'storePeriod'])->name('periods.store');
    Route::get('/business-periods/{period}', [OperationsController::class, 'period'])->whereUuid('period')->name('periods.show');
    Route::post('/business-periods/{period}/activate', [OperationsController::class, 'activatePeriod'])->whereUuid('period')->name('periods.activate');
    Route::post('/business-periods/{period}/cancel', [OperationsController::class, 'cancelPeriod'])->whereUuid('period')->name('periods.cancel');
    Route::post('/business-periods/{period}/close', [OperationsController::class, 'closePeriod'])->whereUuid('period')->name('periods.close');
    Route::post('/business-periods/{period}/sites/{siteId}/skip', [OperationsController::class, 'skipPeriodSite'])->whereUuid(['period', 'siteId'])->name('periods.skip');

    Route::get('/shifts', [OperationsController::class, 'shifts'])->name('shifts.index');
    Route::get('/shifts/{shift}', [OperationsController::class, 'shift'])->whereUuid('shift')->name('shifts.show');
    Route::get('/shifts/{shift}/close-report', [OperationsController::class, 'closeReport'])->whereUuid('shift')->name('shifts.close-report');
    Route::post('/shifts/{shift}/close', [OperationsController::class, 'closeShift'])->whereUuid('shift')->name('shifts.close');

    Route::get('/stock-counts', [OperationsController::class, 'stockCounts'])->name('stock-counts.index');
    Route::get('/stock-counts/{count}', [OperationsController::class, 'stockCount'])->whereUuid('count')->name('stock-counts.show');
    Route::post('/stock-counts/{count}/approve', [OperationsController::class, 'approveStockCount'])->whereUuid('count')->name('stock-counts.approve');
    Route::post('/stock-counts/{count}/return', [OperationsController::class, 'returnStockCount'])->whereUuid('count')->name('stock-counts.return');
    Route::post('/stock-counts/{count}/cancel', [OperationsController::class, 'cancelStockCount'])->whereUuid('count')->name('stock-counts.cancel');

    // Receivable Cutovers, Customer Accounts, Payment Receipts & Settlement Corrections
    Route::get('/receivable-cutovers', [OperationsController::class, 'cutovers'])->name('cutovers.index');
    Route::post('/receivable-cutovers', [OperationsController::class, 'prepareCutover'])->name('cutovers.prepare');
    Route::get('/receivable-cutovers/{batch}', [OperationsController::class, 'cutover'])->whereUuid('batch')->name('cutovers.show');
    Route::post('/receivable-cutovers/{batch}/freeze', [OperationsController::class, 'freezeCutover'])->whereUuid('batch')->name('cutovers.freeze');
    Route::post('/receivable-cutovers/{batch}/activate', [OperationsController::class, 'activateCutover'])->whereUuid('batch')->name('cutovers.activate');

    Route::get('/customer-accounts', [OperationsController::class, 'customerAccounts'])->name('accounts.index');
    Route::get('/customer-accounts/{account}', [OperationsController::class, 'customerAccount'])->whereUuid('account')->name('accounts.show');
    Route::get('/customers/{customer}/opening-receivable', [OperationsController::class, 'openingReceivableContext'])->whereUuid('customer')->name('accounts.opening-context');
    Route::post('/opening-receivables', [OperationsController::class, 'postOpeningReceivable'])->name('accounts.opening.post');
    Route::post('/receivable-adjustments', [OperationsController::class, 'postReceivableAdjustment'])->name('accounts.adjustments.post');

    Route::get('/payment-receipts', [OperationsController::class, 'paymentReceipts'])->name('receipts.index');
    Route::get('/payment-receipts/{receipt}', [OperationsController::class, 'paymentReceipt'])->whereUuid('receipt')->name('receipts.show');
    Route::get('/payment-receipts/{receipt}/settlement-state', [OperationsController::class, 'receiptSettlementState'])->whereUuid('receipt')->name('receipts.settlement-state');
    Route::get('/settlement-corrections', [OperationsController::class, 'settlementCorrections'])->name('corrections.index');
    Route::get('/settlement-corrections/{correction}', [OperationsController::class, 'settlementCorrection'])->whereUuid('correction')->name('corrections.show');
    Route::post('/payment-receipts/{receipt}/corrections/preview', [OperationsController::class, 'previewAmountCorrection'])->whereUuid('receipt')->name('corrections.amount.preview');
    Route::post('/payment-receipts/{receipt}/corrections', [OperationsController::class, 'storeAmountCorrection'])->whereUuid('receipt')->name('corrections.amount.store');
    Route::post('/payment-receipts/{receipt}/customer-corrections/preview', [OperationsController::class, 'previewCustomerCorrection'])->whereUuid('receipt')->name('corrections.customer.preview');
    Route::post('/payment-receipts/{receipt}/customer-corrections', [OperationsController::class, 'storeCustomerCorrection'])->whereUuid('receipt')->name('corrections.customer.store');
    Route::post('/settlement-corrections/{correction}/approval-preview', [OperationsController::class, 'previewCorrectionApproval'])->whereUuid('correction')->name('corrections.approval-preview');
    Route::post('/settlement-corrections/{correction}/approve', [OperationsController::class, 'approveCorrection'])->whereUuid('correction')->name('corrections.approve');
    Route::post('/settlement-corrections/{correction}/reject', [OperationsController::class, 'rejectCorrection'])->whereUuid('correction')->name('corrections.reject');

    // Cash Sessions, Sources, Counts, Handovers, Fund Movements (read + office approvals/confirmations only)
    Route::get('/cash-sources', [OperationsController::class, 'cashSources'])->name('cash.sources.index');
    Route::post('/cash-sources', [OperationsController::class, 'confirmCashSource'])->name('cash.sources.confirm');
    Route::get('/cash-sources/{source}', [OperationsController::class, 'cashSource'])->whereUuid('source')->name('cash.sources.show');
    Route::get('/cash-sessions', [OperationsController::class, 'cashSessions'])->name('cash.sessions.index');
    Route::get('/cash-sessions/{session}', [OperationsController::class, 'cashSession'])->whereUuid('session')->name('cash.sessions.show');
    Route::get('/cash-counts', [OperationsController::class, 'cashCounts'])->name('cash.counts.index');
    Route::get('/cash-counts/{count}', [OperationsController::class, 'cashCount'])->whereUuid('count')->name('cash.counts.show');
    Route::get('/shifts/{shift}/cash-count', [OperationsController::class, 'shiftCashCount'])->whereUuid('shift')->name('cash.counts.shift');
    Route::post('/cash-counts/{count}/approve', [OperationsController::class, 'approveCashCount'])->whereUuid('count')->name('cash.counts.approve');
    Route::post('/cash-counts/{count}/return', [OperationsController::class, 'returnCashCount'])->whereUuid('count')->name('cash.counts.return');
    Route::get('/cash-handovers', [OperationsController::class, 'cashHandovers'])->name('cash.handovers.index');
    Route::get('/cash-handovers/{handover}', [OperationsController::class, 'cashHandover'])->whereUuid('handover')->name('cash.handovers.show');
    Route::get('/cash-handover-lines/{line}', [OperationsController::class, 'cashHandoverLine'])->whereUuid('line')->name('cash.handovers.line');
    Route::post('/cash-handover-lines/{line}/resolve', [OperationsController::class, 'resolveCashHandoverLine'])->whereUuid('line')->name('cash.handovers.resolve');
    Route::get('/cash-fund-movements', [OperationsController::class, 'cashFundMovements'])->name('cash.fund-movements.index');
    Route::get('/cash-fund-movements/{movement}', [OperationsController::class, 'cashFundMovement'])->whereUuid('movement')->name('cash.fund-movements.show');
    Route::post('/cash-fund-movements/{movement}/confirm-preview', [OperationsController::class, 'previewFundMovementConfirmation'])->whereUuid('movement')->name('cash.fund-movements.confirm-preview');
    Route::post('/cash-fund-movements/{movement}/confirm', [OperationsController::class, 'confirmFundMovement'])->whereUuid('movement')->name('cash.fund-movements.confirm');
    Route::post('/cash-fund-movements/{movement}/cancel', [OperationsController::class, 'cancelFundMovement'])->whereUuid('movement')->name('cash.fund-movements.cancel');

    // Historical Inter-Site Transfers (100% read-only)
    Route::get('/transfers', [OperationsController::class, 'transfers'])->name('transfers.index');
    Route::get('/transfers/{transfer}', [OperationsController::class, 'transfer'])->whereUuid('transfer')->name('transfers.show');
    Route::get('/transfer-discrepancies', [OperationsController::class, 'transferDiscrepancies'])->name('transfers.discrepancies.index');
    Route::get('/transfer-discrepancies/{discrepancy}', [OperationsController::class, 'transferDiscrepancy'])->whereUuid('discrepancy')->name('transfers.discrepancies.show');

    // Operational & Financial Reports + CSV Exports
    Route::get('/reports/payments/exports/{export}', [ReportsController::class, 'downloadFinancial'])->whereUuid('export')->name('reports.payments.exports.download');
    Route::get('/reports/payments/{kind}', [ReportsController::class, 'showFinancial'])->whereIn('kind', array_keys(FinancialReportKinds::SLUGS))->name('reports.payments.show');
    Route::post('/reports/payments/{kind}/exports', [ReportsController::class, 'exportFinancial'])->whereIn('kind', array_keys(FinancialReportKinds::SLUGS))->name('reports.payments.exports.store');

    Route::get('/reports/{kind}', [ReportsController::class, 'showOperational'])->whereIn('kind', ['dashboard', 'sales', 'stock', 'costs', 'waste', 'transfers'])->name('reports.show');
    Route::post('/reports/{kind}/exports', [ReportsController::class, 'exportOperational'])->whereIn('kind', ['dashboard', 'sales', 'stock', 'costs', 'waste', 'transfers'])->name('reports.exports.store');
    Route::get('/report-exports/{export}', [ReportsController::class, 'downloadOperational'])->whereUuid('export')->name('reports.exports.download');

    // Notifications inbox, preferences, Admin broadcast announcements, FCM push & Reverb realtime WebSocket
    Route::post('/broadcasting/auth', [NotificationsController::class, 'broadcastAuth'])->name('notifications.broadcasting.auth');
    Route::get('/notifications', [NotificationsController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/unread-count', [NotificationsController::class, 'unreadCount'])->name('notifications.unread-count');
    Route::get('/notifications/realtime-config', [NotificationsController::class, 'realtimeConfig'])->name('notifications.realtime-config');
    Route::put('/notifications/read-all', [NotificationsController::class, 'readAll'])->name('notifications.read-all');
    Route::get('/notifications/announcements', [NotificationsController::class, 'announcements'])->name('notifications.announcements.index');
    Route::post('/notifications/announcements', [NotificationsController::class, 'sendAnnouncement'])->name('notifications.announcements.store');
    Route::get('/notifications/announcements/{announcement}', [NotificationsController::class, 'showAnnouncement'])->whereUuid('announcement')->name('notifications.announcements.show');
    Route::get('/notifications/push/status', [NotificationsController::class, 'pushStatus'])->name('notifications.push.status');
    Route::post('/notifications/push/retry-config-errors', [NotificationsController::class, 'retryPushConfigErrors'])->name('notifications.push.retry-config-errors');
    Route::get('/notifications/{id}', [NotificationsController::class, 'show'])->whereUuid('id')->name('notifications.show');
    Route::put('/notifications/{id}/read', [NotificationsController::class, 'read'])->whereUuid('id')->name('notifications.read');
    Route::get('/me/notification-preferences', [NotificationsController::class, 'preferences'])->name('notifications.preferences.show');
    Route::put('/me/notification-preferences', [NotificationsController::class, 'updatePreferences'])->name('notifications.preferences.update');
});
