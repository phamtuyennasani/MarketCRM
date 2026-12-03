<?php

declare(strict_types=1);

namespace App\Providers;

use App\Modules\Payments\Contracts\CheckoutContextProvider;
use App\Modules\Payments\Contracts\CustomerFinancialInitialization;
use App\Modules\Payments\Contracts\PaymentInformation;
use App\Modules\Payments\Contracts\ShiftModePolicy;
use App\Modules\Payments\FullPaymentInformation;
use App\Modules\Payments\FullShiftModePolicy;
use App\Modules\Payments\NativeCustomerFinancialInitialization;
use App\Modules\Payments\NullCheckoutContextProvider;
use App\Modules\Payments\NullCustomerFinancialInitialization;
use App\Modules\Payments\NullPaymentInformation;
use App\Modules\Payments\Services\PaymentContexts;
use App\Modules\Payments\StockOnlyShiftModePolicy;
use Illuminate\Support\ServiceProvider;

final class PaymentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $full = $this->app->make('config')->get('crm.schema_profile') === 'full';

        $this->app->bind(CustomerFinancialInitialization::class, $full ? NativeCustomerFinancialInitialization::class : NullCustomerFinancialInitialization::class);
        $this->app->bind(PaymentInformation::class, $full ? FullPaymentInformation::class : NullPaymentInformation::class);
        $this->app->bind(ShiftModePolicy::class, $full ? FullShiftModePolicy::class : StockOnlyShiftModePolicy::class);
        $this->app->bind(CheckoutContextProvider::class, $full ? PaymentContexts::class : NullCheckoutContextProvider::class);
    }
}
