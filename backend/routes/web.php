<?php

declare(strict_types=1);

use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\CrmPageController;
use App\Http\Controllers\Web\DashboardPageController;
use App\Http\Controllers\Web\BusinessPeriodsController;
use App\Http\Controllers\Web\LotPricingPageController;
use App\Http\Controllers\Web\ProductCatalogController;
use App\Http\Controllers\Web\CustomerDebtController;
use App\Http\Controllers\Web\CashReviewController;
use App\Http\Controllers\Web\PurchasingPageController;
use App\Http\Controllers\Web\PurchasePlanCreateController;
use App\Http\Controllers\Web\PlanDetailController;
use App\Http\Controllers\Web\DirectReceiptCreateController;
use App\Http\Controllers\Web\LotPricingFocusController;
use App\Http\Controllers\Web\InventoryPageController;
use App\Http\Controllers\Web\InventoryStockController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Support\Crm\Screens;
use Illuminate\Support\Facades\Route;

Route::middleware(HandleInertiaRequests::class)->group(function (): void {
    Route::middleware('guest:web')->group(function (): void {
        Route::get('/login', [AuthController::class, 'loginPage'])->name('login');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login.store');
        Route::get('/forgot-password', [AuthController::class, 'forgotPasswordPage'])->name('password.request');
        Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->middleware('throttle:5,1')->name('password.email');
        Route::get('/reset-password/{token}', [AuthController::class, 'resetPasswordPage'])->name('password.reset');
        Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:5,1')->name('password.update');
    });

    Route::middleware(['auth:web', 'active'])->group(function (): void {
        Route::get('/', [AuthController::class, 'welcome'])->name('home');
        Route::get('/crm/dashboard', [DashboardPageController::class, 'index'])->name('crm.dashboard');
        Route::get('/crm/dashboard/data', [DashboardPageController::class, 'data'])->name('crm.dashboard.data');
        Route::get('/crm/dashboard/sites', [DashboardPageController::class, 'sites'])->name('crm.dashboard.sites');
        Route::get('/crm/dashboard/periods', [DashboardPageController::class, 'periods'])->name('crm.dashboard.periods');
        Route::get('/crm/dashboard/export', [DashboardPageController::class, 'export'])->name('crm.dashboard.export');
        Route::get('/crm/purchase-plans', [PurchasingPageController::class, 'index'])->name('crm.purchase-plans');
        Route::get('/crm/purchase-plans/data', [PurchasingPageController::class, 'data'])->name('crm.purchase-plans.data');
        Route::get('/crm/purchase-plans/sites', [PurchasingPageController::class, 'sites'])->name('crm.purchase-plans.sites');
        Route::get('/crm/purchase-plans/export', [PurchasingPageController::class, 'export'])->name('crm.purchase-plans.export');
        Route::get('/crm/purchase-plans/create', [PurchasePlanCreateController::class, 'show'])->name('crm.purchase-plans.create');
        Route::get('/crm/purchase-plans/create/options', [PurchasePlanCreateController::class, 'options'])->name('crm.purchase-plans.create.options');
        Route::get('/crm/purchase-plans/{plan}', [PlanDetailController::class, 'plan'])->whereUuid('plan')->name('crm.purchase-plans.show');
        Route::get('/crm/purchase-plans/{plan}/stitch-data', [PlanDetailController::class, 'planData'])->whereUuid('plan')->name('crm.purchase-plans.stitch-data');
        Route::get('/crm/goods-receipts/create', [DirectReceiptCreateController::class, 'show'])->name('crm.goods-receipts.create');
        Route::get('/crm/goods-receipts/create/options', [DirectReceiptCreateController::class, 'options'])->name('crm.goods-receipts.create.options');
        Route::get('/crm/goods-receipts/create/delivery', [DirectReceiptCreateController::class, 'delivery'])->name('crm.goods-receipts.create.delivery');
        Route::get('/crm/goods-receipts/{receipt}', [PlanDetailController::class, 'receipt'])->whereUuid('receipt')->name('crm.goods-receipts.show');
        Route::get('/crm/goods-receipts/{receipt}/stitch-data', [PlanDetailController::class, 'receiptData'])->whereUuid('receipt')->name('crm.goods-receipts.stitch-data');
        Route::get('/crm/lot-costs', [LotPricingPageController::class, 'index'])->name('crm.lot-costs');
        Route::get('/crm/lot-costs/data', [LotPricingPageController::class, 'data'])->name('crm.lot-costs.data');
        Route::get('/crm/lot-costs/sites', [LotPricingPageController::class, 'sites'])->name('crm.lot-costs.sites');
        Route::get('/crm/lot-costs/suppliers', [LotPricingPageController::class, 'suppliers'])->name('crm.lot-costs.suppliers');
        Route::get('/crm/lot-costs/export', [LotPricingPageController::class, 'export'])->name('crm.lot-costs.export');
        Route::get('/crm/lot-costs/{lot}/focus', LotPricingFocusController::class)->whereUuid('lot')->name('crm.lot-costs.focus');
        Route::get('/crm/business-periods', [BusinessPeriodsController::class, 'show'])->name('crm.business-periods');
        Route::get('/crm/business-periods/data', [BusinessPeriodsController::class, 'data'])->name('crm.business-periods.data');
        Route::get('/crm/products', [ProductCatalogController::class, 'show'])->name('crm.products');
        Route::get('/crm/products/data', [ProductCatalogController::class, 'data'])->name('crm.products.data');
        Route::get('/crm/products/export', [ProductCatalogController::class, 'export'])->name('crm.products.export');
        Route::get('/crm/customers', [CustomerDebtController::class, 'show'])->name('crm.customers');
        Route::get('/crm/customers/data', [CustomerDebtController::class, 'data'])->name('crm.customers.data');
        Route::get('/crm/customers/sites', [CustomerDebtController::class, 'sites'])->name('crm.customers.sites');
        Route::get('/crm/customers/export', [CustomerDebtController::class, 'export'])->name('crm.customers.export');
        Route::get('/crm/payment-receipts', [CashReviewController::class, 'show'])->name('crm.payment-receipts');
        Route::get('/crm/payment-receipts/data', [CashReviewController::class, 'data'])->name('crm.payment-receipts.data');
        Route::get('/crm/payment-receipts/sites', [CashReviewController::class, 'sites'])->name('crm.payment-receipts.sites');
        Route::get('/crm/payment-receipts/export', [CashReviewController::class, 'export'])->name('crm.payment-receipts.export');
        Route::get('/crm/inventory', [InventoryStockController::class, 'show'])->name('crm.inventory');
        Route::get('/crm/inventory/stitch-data', [InventoryStockController::class, 'data'])->name('crm.inventory.stitch-data');
        Route::get('/crm/inventory/stitch-sites', [InventoryStockController::class, 'sites'])->name('crm.inventory.stitch-sites');
        Route::get('/crm/inventory/stitch-products', [InventoryStockController::class, 'products'])->name('crm.inventory.stitch-products');
        Route::get('/crm/inventory/export', [InventoryStockController::class, 'export'])->name('crm.inventory.export');
        Route::get('/crm/inventory/data', [InventoryPageController::class, 'data'])->name('crm.inventory.data');
        Route::get('/crm/inventory/sites', [InventoryPageController::class, 'sites'])->name('crm.inventory.sites');
        Route::get('/crm/capabilities', [CrmPageController::class, 'capabilities'])->name('crm.capabilities');
        Route::get('/crm/lookups/sites', [CrmPageController::class, 'sites'])->name('crm.lookups.sites');
        Route::get('/crm/lookups/permissions', [CrmPageController::class, 'permissions'])->name('crm.lookups.permissions');
        Route::get('/crm/{screen}/{record?}', [CrmPageController::class, 'show'])->whereIn('screen', array_keys(Screens::PERMISSIONS))->where('record', 'create|[0-9a-fA-F-]{36}')->name('crm.resource');
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    });
});
