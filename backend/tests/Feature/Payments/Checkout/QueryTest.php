<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Checkout;

use App\Models\Customer;
use App\Models\CustomerSiteAccount;
use App\Models\Site;
use App\Modules\Payments\Queries\PaymentReceiptQuery;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

final class QueryTest extends CheckoutApiTestCase
{
    public function test_direct_receipt_reads_are_pure_and_do_not_initialize_any_missing_customer_account(): void
    {
        $this->prepareCashCheckout();
        $sale = $this->apiCheckout();
        $unknown = Customer::factory()->create();
        $this->assertDatabaseMissing('customer_site_accounts', ['site_id' => $this->site->id, 'customer_id' => $unknown->id]);
        $before = $this->rowHashes();
        $query = app(PaymentReceiptQuery::class);
        $list = $query->listing($this->actor, ['site_id' => $this->site->id]);
        $detail = $query->show($this->actor, $sale['receipt_id']);
        $this->assertSame($sale['receipt_id'], $list['data'][0]['id']);
        $this->assertSame('PARTIALLY_PAID', $detail['payment_status_at_checkout']);
        $this->assertSame($before, $this->rowHashes());
        $this->assertDatabaseMissing('customer_site_accounts', ['site_id' => $this->site->id, 'customer_id' => $unknown->id]);
        $this->assertSame(1, CustomerSiteAccount::count());
        $this->assertSame(0, DB::connection('mysql_report')->transactionLevel());
        $this->assertFalse(DB::connection('mysql_report')->getPdo()->inTransaction());
    }

    public function test_foreign_receipt_scope_is_authorized_before_fetching_money_components_or_snapshot(): void
    {
        $this->prepareCashCheckout();
        $sale = $this->apiCheckout();
        $other = Site::factory()->create();
        $reader = $this->paymentActor(['payments.view'], $other);
        $queries = [];
        DB::listen(function (QueryExecuted $event) use (&$queries): void {
            if ($event->connectionName === 'mysql_report') {
                $queries[] = strtolower($event->sql);
            }
        });
        $before = $this->rowHashes();
        try {
            app(PaymentReceiptQuery::class)->show($reader, $sale['receipt_id']);
            $this->fail('Foreign site receipt must not disclose money.');
        } catch (AuthorizationException) {
            $this->assertCount(1, $queries);
            $this->assertStringContainsString('select `id`, `site_id` from `payment_receipts`', $queries[0]);
            $this->assertStringNotContainsString('amount', $queries[0]);
            $this->assertStringNotContainsString('receipt_components', implode(' ', $queries));
            $this->assertStringNotContainsString('sale_settlement_snapshots', implode(' ', $queries));
        }
        $this->assertSame($before, $this->rowHashes());
        $this->assertSame(0, DB::connection('mysql_report')->transactionLevel());
    }

    public function test_history_read_does_not_require_current_operational_enable_or_active_site(): void
    {
        $this->prepareCashCheckout();
        $sale = $this->apiCheckout();
        config(['payments.enabled' => false]);
        $this->site->update(['is_active' => false]);
        $before = $this->rowHashes();
        $query = app(PaymentReceiptQuery::class);
        $this->assertSame('250000', $query->show($this->actor, $sale['receipt_id'])['retained_amount']);
        $this->assertSame(1, $query->listing($this->actor, ['site_id' => $this->site->id, 'kind' => 'CHECKOUT'])['meta']['total']);
        $this->assertSame($before, $this->rowHashes());
    }
}
