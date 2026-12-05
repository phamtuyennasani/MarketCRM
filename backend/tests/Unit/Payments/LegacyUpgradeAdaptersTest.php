<?php

declare(strict_types=1);

namespace Tests\Unit\Payments;

use App\Models\Customer;
use App\Models\User;
use App\Modules\Payments\Contracts\CheckoutContextProvider;
use App\Modules\Payments\Contracts\CustomerFinancialInitialization;
use App\Modules\Payments\Contracts\PaymentInformation;
use App\Modules\Payments\Contracts\ShiftCashLifecycle;
use App\Modules\Payments\Contracts\ShiftCashOpening;
use App\Modules\Payments\Contracts\ShiftModePolicy;
use App\Modules\Payments\Corrections\Contracts\ReceiptGraphReader;
use App\Modules\Payments\CustomerCreationFinancialContext;
use App\Modules\Payments\StockOnlyCashLifecycle;
use App\Modules\Payments\StockOnlyShiftOpening;
use App\Support\Commands\CommandContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Legacy\LegacyCheckoutContextProvider;
use Tests\Support\Legacy\LegacyCustomerFinancialInitialization;
use Tests\Support\Legacy\LegacyPaymentInformation;
use Tests\Support\Legacy\LegacyReceiptGraphReader;
use Tests\Support\Legacy\LegacyShiftModePolicy;

final class LegacyUpgradeAdaptersTest extends TestCase
{
    #[DataProvider('activeAdapters')]
    public function test_active_core_upgrade_adapters_load_against_the_current_financial_contracts(string $adapter, string $contract): void
    {
        // Autoload checks method compatibility before an upgrade worker can touch its database.
        $this->assertTrue(is_subclass_of($adapter, $contract));
    }

    public static function activeAdapters(): array
    {
        return [
            [LegacyCheckoutContextProvider::class, CheckoutContextProvider::class],
            [LegacyCustomerFinancialInitialization::class, CustomerFinancialInitialization::class],
            [LegacyPaymentInformation::class, PaymentInformation::class],
            [LegacyReceiptGraphReader::class, ReceiptGraphReader::class],
            [LegacyShiftModePolicy::class, ShiftModePolicy::class],
            [StockOnlyShiftOpening::class, ShiftCashOpening::class],
            [StockOnlyCashLifecycle::class, ShiftCashLifecycle::class],
        ];
    }

    public function test_core_customer_creation_has_no_financial_observation_or_database_effect(): void
    {
        $actor = new User;
        $command = new CommandContext('10000000-0000-4000-8000-000000000001', 'catalog.customers.save', 'legacy-upgrade-adapter');
        $adapter = new LegacyCustomerFinancialInitialization;

        $observation = $adapter->beforeCreate($actor, null, $command);
        $this->assertEquals(new CustomerCreationFinancialContext, $observation);
        // This unit test has no application/database connection: a financial write would fail.
        $adapter->afterCreate($actor, new Customer, $observation, $command);
    }
}
