<?php

declare(strict_types=1);

namespace App\Providers;

use App\Modules\Identity\Access;
use App\Modules\Notifications\Sources\SourceRegistry;
use App\Modules\Payments\CashClose\Notifications\CashHandoverNotifications;
use App\Modules\Payments\CashClose\Notifications\CashHandoverSourceResolver;
use App\Modules\Payments\CashClose\Services\ShiftCashLifecycleService;
use App\Modules\Payments\Contracts\CheckoutContextProvider;
use App\Modules\Payments\Contracts\CustomerFinancialInitialization;
use App\Modules\Payments\Contracts\PaymentInformation;
use App\Modules\Payments\Contracts\SaleReturnFinancialBridge;
use App\Modules\Payments\Contracts\ShiftCashLifecycle;
use App\Modules\Payments\Contracts\ShiftCashOpening;
use App\Modules\Payments\Contracts\ShiftModePolicy;
use App\Modules\Payments\Corrections\Contracts\ReceiptGraphReader;
use App\Modules\Payments\Corrections\Notifications\CorrectionNotifications;
use App\Modules\Payments\Corrections\Notifications\CorrectionSourceResolver;
use App\Modules\Payments\Corrections\Queries\DatabaseReceiptGraphReader;
use App\Modules\Payments\NativeCustomerFinancialInitialization;
use App\Modules\Payments\Notifications\PaymentReceiptNotifications;
use App\Modules\Payments\Notifications\PaymentReceiptSourceResolver;
use App\Modules\Payments\PaymentInformationService;
use App\Modules\Payments\Refunds\Notifications\RefundNotifications;
use App\Modules\Payments\Refunds\Notifications\RefundSourceResolver;
use App\Modules\Payments\Refunds\Services\SaleReturnFinancialService;
use App\Modules\Payments\Services\PaymentContexts;
use App\Modules\Payments\ShiftCashOpeningService;
use App\Modules\Payments\SiteShiftModePolicy;
use Illuminate\Support\ServiceProvider;

final class PaymentsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $categories = $this->app->make('config')->get('notifications.categories', []);
        $this->app->make('config')->set('notifications.categories', array_values(array_unique([...$categories, 'finance'])));
        $sources = $this->app->make(SourceRegistry::class);
        foreach (CashHandoverNotifications::TYPES as $type) {
            $sources->register($type, new CashHandoverSourceResolver($type, $this->app->make(Access::class)));
        }
        foreach ([CorrectionNotifications::REQUESTED, CorrectionNotifications::POSTED, CorrectionNotifications::REJECTED] as $type) {
            $sources->register($type, new CorrectionSourceResolver($type, $this->app->make(Access::class)));
        }
        foreach ([RefundNotifications::REQUESTED, RefundNotifications::APPROVED, RefundNotifications::AVAILABLE] as $type) {
            $sources->register($type, new RefundSourceResolver($type, $this->app->make(Access::class)));
        }
        $sources->register(
            PaymentReceiptNotifications::POSTED,
            new PaymentReceiptSourceResolver($this->app->make(Access::class)),
        );
    }

    public function register(): void
    {
        $this->app->bind(ShiftCashLifecycle::class, ShiftCashLifecycleService::class);
        $this->app->bind(ShiftCashOpening::class, ShiftCashOpeningService::class);
        $this->app->bind(ReceiptGraphReader::class, DatabaseReceiptGraphReader::class);
        $this->app->bind(CustomerFinancialInitialization::class, NativeCustomerFinancialInitialization::class);
        $this->app->bind(PaymentInformation::class, PaymentInformationService::class);
        $this->app->bind(ShiftModePolicy::class, SiteShiftModePolicy::class);
        $this->app->bind(CheckoutContextProvider::class, PaymentContexts::class);
        $this->app->bind(SaleReturnFinancialBridge::class, SaleReturnFinancialService::class);
    }
}
