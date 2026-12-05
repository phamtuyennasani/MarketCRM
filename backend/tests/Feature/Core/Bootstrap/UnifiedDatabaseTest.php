<?php

namespace Tests\Feature\Core\Bootstrap;

use App\Modules\Payments\Contracts\CheckoutContextProvider;
use App\Modules\Payments\Contracts\PaymentInformation;
use App\Modules\Payments\Contracts\ShiftCashOpening;
use App\Modules\Payments\PaymentInformationService;
use App\Modules\Payments\Services\PaymentContexts;
use App\Modules\Payments\ShiftCashOpeningService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Support\TestSchemaLifecycle;
use Tests\TestCase;

class UnifiedDatabaseTest extends TestCase
{
    public function test_a_fresh_database_installs_every_module_in_one_migration_run(): void
    {
        $this->assertFalse(config()->has('crm.schema_profile'));
        $this->assertSame(33, DB::table('migrations')->count());
        $this->assertCount(122, TestSchemaLifecycle::tableListing(DB::connection()));
        foreach (['stock_balances', 'sales', 'customer_site_accounts', 'receivable_entries', 'payment_receipts', 'cash_sessions',
            'settlement_corrections', 'refund_payouts', 'cash_counts', 'cash_handovers', 'notification_announcements'] as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }
    }

    public function test_financial_services_always_use_the_application_implementations(): void
    {
        $this->assertInstanceOf(PaymentInformationService::class, app(PaymentInformation::class));
        $this->assertInstanceOf(ShiftCashOpeningService::class, app(ShiftCashOpening::class));
        $this->assertInstanceOf(PaymentContexts::class, app(CheckoutContextProvider::class));
    }

    public function test_an_operational_payment_stop_does_not_remove_schema_or_routes(): void
    {
        config(['payments.enabled' => false]);
        $routes = collect(Route::getRoutes())->map(fn ($route) => $route->uri())->all();
        foreach (['api/v1/customer-accounts', 'api/v1/payment-receipts', 'api/v1/cash-sessions', 'api/v1/receivable-cutovers',
            'api/v1/refund-obligations', 'api/v1/cash-counts', 'api/v1/cash-handovers'] as $uri) {
            $this->assertContains($uri, $routes);
        }
        $this->assertTrue(Schema::hasTable('cash_events'));
    }
}
