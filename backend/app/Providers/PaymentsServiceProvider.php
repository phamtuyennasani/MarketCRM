<?php

declare(strict_types=1);

namespace App\Providers;

use App\Modules\Identity\Access;
use App\Modules\Notifications\Sources\SourceRegistry;
use App\Modules\Payments\CashClose\Notifications\CashHandoverNotifications;
use App\Modules\Payments\CashClose\Notifications\CashHandoverSourceResolver;
use App\Modules\Payments\CashClose\Services\FullShiftCashLifecycle;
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
use App\Modules\Payments\Corrections\Queries\NullReceiptGraphReader;
use App\Modules\Payments\FullPaymentInformation;
use App\Modules\Payments\FullShiftCashOpening;
use App\Modules\Payments\FullShiftModePolicy;
use App\Modules\Payments\NativeCustomerFinancialInitialization;
use App\Modules\Payments\NullCheckoutContextProvider;
use App\Modules\Payments\NullCustomerFinancialInitialization;
use App\Modules\Payments\NullPaymentInformation;
use App\Modules\Payments\NullSaleReturnFinancialBridge;
use App\Modules\Payments\NullShiftCashLifecycle;
use App\Modules\Payments\NullShiftCashOpening;
use App\Modules\Payments\Refunds\Notifications\RefundNotifications;
use App\Modules\Payments\Refunds\Notifications\RefundSourceResolver;
use App\Modules\Payments\Refunds\Services\FullSaleReturnFinancialBridge;
use App\Modules\Payments\Services\PaymentContexts;
use App\Modules\Payments\StockOnlyShiftModePolicy;
use Illuminate\Support\ServiceProvider;

final class PaymentsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->make('config')->get('crm.schema_profile') !== 'full') {
            return;
        }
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
    }

    public function register(): void
    {
        $full = $this->app->make('config')->get('crm.schema_profile') === 'full';

        $this->app->bind(ShiftCashLifecycle::class, $full ? FullShiftCashLifecycle::class : NullShiftCashLifecycle::class);
        $this->app->bind(ShiftCashOpening::class, $full ? FullShiftCashOpening::class : NullShiftCashOpening::class);

        $this->app->bind(ReceiptGraphReader::class,
            $full ? DatabaseReceiptGraphReader::class
                : NullReceiptGraphReader::class);

        $this->app->bind(CustomerFinancialInitialization::class, $full ? NativeCustomerFinancialInitialization::class : NullCustomerFinancialInitialization::class);
        $this->app->bind(PaymentInformation::class, $full ? FullPaymentInformation::class : NullPaymentInformation::class);
        $this->app->bind(ShiftModePolicy::class, $full ? FullShiftModePolicy::class : StockOnlyShiftModePolicy::class);
        $this->app->bind(CheckoutContextProvider::class, $full ? PaymentContexts::class : NullCheckoutContextProvider::class);
        $this->app->bind(SaleReturnFinancialBridge::class, $full ? FullSaleReturnFinancialBridge::class : NullSaleReturnFinancialBridge::class);
    }
}
