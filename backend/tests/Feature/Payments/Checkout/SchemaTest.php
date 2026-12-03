<?php

namespace Tests\Feature\Payments\Checkout;

use App\Models\Customer;
use App\Models\PaymentReceipt;
use App\Models\ReceiptComponent;
use App\Models\Sale;
use App\Models\SaleSettlementSnapshot;
use App\Models\Site;
use App\Support\Database\TestDatabaseGuard;
use App\Support\Errors\DomainError;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CashCloseSchemaCheckpoint;
use Tests\Support\TestSandboxLease;
use Tests\Support\TestSchemaLifecycle;
use Tests\Support\UsesCommittedTransferDatabase;

class SchemaTest extends TestCase
{
    use CheckoutSchemaFixtures, DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    private const MIGRATION = '2026_12_03_010000_create_checkout_payment_tables';

    protected function setUp(): void
    {
        parent::setUp();
        $this->checkoutSchemaFixture();
    }

    private function assertDdlOwner(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
        TestSandboxLease::verifyOwned(DB::connection());
        TestSchemaLifecycle::assertOutsideTransaction(DB::connection());
    }

    public function test_unpaid_sale_can_link_its_positive_credit_without_a_receipt_or_customer_cash_event(): void
    {
        $snapshot = $this->checkoutSchemaSnapshot();
        $entry = $this->checkoutSchemaCreditEntry($snapshot);
        DB::table('sale_settlement_snapshots')->where('id', $snapshot)->update(['status' => 'POSTED', 'credit_entry_id' => $entry]);
        $this->assertDatabaseCount('payment_receipts', 0);
        $this->assertDatabaseCount('receipt_components', 0);
        $this->assertSame(0, DB::table('cash_events')->where('event_type', 'CUSTOMER_RECEIPT')->count());
        $this->assertSame($entry, SaleSettlementSnapshot::findOrFail($snapshot)->credit_entry_id);
        $this->reject(fn () => $this->checkoutSchemaCreditEntry($snapshot, ['sequence' => 3]), 1062);
    }

    public function test_receipt_and_immutable_components_support_one_cash_event_in_the_immediate_fk_cycle(): void
    {
        $receipt = $this->checkoutSchemaReceipt();
        $this->checkoutSchemaComponent($receipt);
        $event = $this->checkoutSchemaCashEvent($receipt);
        DB::table('payment_receipts')->where('id', $receipt)->update(['status' => 'POSTED', 'cash_event_id' => $event]);
        $this->assertSame($event, PaymentReceipt::findOrFail($receipt)->cash_event_id);
        $this->assertSame('400000', PaymentReceipt::findOrFail($receipt)->components()->sole()->amount);
        $this->reject(fn () => $this->checkoutSchemaComponent($receipt), 1062);
        $this->reject(fn () => $this->checkoutSchemaCashEvent($receipt, ['sequence' => 3]), 1062);
    }

    public function test_anonymous_retail_still_has_nonnullable_sale_site_shift_period_kind_and_session_fks(): void
    {
        $sale = $this->checkoutSchemaSale('RETAIL');
        $retail = ['sale_id' => $sale->id, 'sale_kind_context' => 'RETAIL', 'customer_id' => null, 'account_id' => null,
            'account_version_before' => null, 'account_version_after' => null, 'debt_before' => '0', 'debt_after' => '0'];
        $receipt = $this->checkoutSchemaReceipt($retail);
        $this->assertNull(PaymentReceipt::findOrFail($receipt)->customer_id);
        $other = Sale::factory()->create(['sale_kind' => 'RETAIL', 'customer_id' => null]);
        $this->reject(fn () => $this->checkoutSchemaReceipt([...$retail, 'sale_id' => $other->id]), 1452);
        $unclaimed = $this->checkoutSchemaSale('RETAIL');
        $this->reject(fn () => $this->checkoutSchemaReceipt([...$retail, 'sale_id' => $unclaimed->id, 'site_id' => Site::factory()->create()->id]), 1452);
        // Exact nullable customer equality is a typed proof/reconcile invariant;
        // these conditional customer FKs intentionally do not claim NULL equality.
    }

    public function test_retail_cannot_add_debt_component_or_fabricate_a_wholesale_context(): void
    {
        $sale = $this->checkoutSchemaSale('RETAIL');
        $receipt = $this->checkoutSchemaReceipt(['sale_id' => $sale->id, 'sale_kind_context' => 'RETAIL', 'customer_id' => null, 'account_id' => null,
            'account_version_before' => null, 'account_version_after' => null, 'debt_before' => '0', 'debt_after' => '0']);
        $this->reject(fn () => $this->checkoutSchemaComponent($receipt, 'DEBT_COLLECTION'), 3819);
        $this->reject(fn () => $this->row('receipt_components', ['receipt_id' => $receipt, 'receipt_kind' => 'CHECKOUT',
            'sale_kind_context' => 'WHOLESALE', 'kind' => 'DEBT_COLLECTION', 'amount' => '1']), 1452);
    }

    public function test_kind_account_customer_and_sale_links_reject_cross_scope_or_missing_required_members(): void
    {
        $this->reject(fn () => $this->checkoutSchemaReceipt(['sale_id' => null]), 3819);
        $this->reject(fn () => $this->checkoutSchemaReceipt(['customer_id' => null]), 3819);
        $other = Customer::factory()->create();
        $this->reject(fn () => $this->checkoutSchemaReceipt(['customer_id' => $other->id]), 1452);
        $this->reject(fn () => $this->checkoutSchemaReceipt(['account_id' => $this->account($other)]), 1452);
        $standalone = $this->checkoutSchemaReceipt(['kind' => 'DEBT_COLLECTION', 'sale_kind_context' => 'NONE', 'sale_id' => null]);
        $this->reject(fn () => $this->checkoutSchemaComponent($standalone, 'CURRENT_SALE'), 3819);
    }

    public function test_zero_receipt_zero_component_and_zero_customer_cash_event_are_not_permitted(): void
    {
        $this->reject(fn () => $this->checkoutSchemaReceipt(['amount_tendered' => '0', 'retained_amount' => '0']), 3819);
        $receipt = $this->checkoutSchemaReceipt();
        $this->reject(fn () => $this->checkoutSchemaComponent($receipt, 'CURRENT_SALE', '0'), 3819);
        $this->reject(fn () => $this->checkoutSchemaCashEvent($receipt, ['signed_amount' => '0']), 3819);
        $this->reject(fn () => $this->checkoutSchemaCashEvent($receipt, ['source_type' => 'CASH_SESSION']), 3819);
    }

    public function test_reciprocal_backreferences_cannot_point_to_another_sources_event_or_entry(): void
    {
        $first = $this->checkoutSchemaReceipt();
        $second = $this->checkoutSchemaReceipt();
        $wrong = $this->checkoutSchemaCashEvent($second);
        $this->reject(fn () => DB::table('payment_receipts')->where('id', $first)->update(['status' => 'POSTED', 'cash_event_id' => $wrong]), 1452);
        $snapshot = $this->checkoutSchemaSnapshot();
        $otherSnapshot = $this->checkoutSchemaSnapshot();
        $entry = $this->checkoutSchemaCreditEntry($otherSnapshot);
        $this->reject(fn () => DB::table('sale_settlement_snapshots')->where('id', $snapshot)->update(['status' => 'POSTED', 'credit_entry_id' => $entry]), 1452);
    }

    public function test_new_typed_legs_require_their_actual_parent_and_preserve_global_source_leg_uniqueness(): void
    {
        $snapshot = $this->checkoutSchemaSnapshot();
        $this->reject(fn () => $this->checkoutSchemaCreditEntry($snapshot, ['sale_settlement_snapshot_id' => null]), 3819);
        $this->reject(fn () => $this->checkoutSchemaCreditEntry($snapshot, ['source_leg' => 'ADJUSTMENT']), 3819);
        $this->checkoutSchemaCreditEntry($snapshot);
        $this->reject(fn () => $this->checkoutSchemaCreditEntry($snapshot, ['sequence' => 3]), 1062);
    }

    public function test_collection_entry_requires_a_negative_delta_and_exact_receipt_account_and_source(): void
    {
        $receipt = $this->checkoutSchemaReceipt(['kind' => 'DEBT_COLLECTION', 'sale_kind_context' => 'NONE', 'sale_id' => null,
            'debt_after' => '600000', 'account_version_after' => 3]);
        $this->reject(fn () => $this->checkoutSchemaDebtEntry($receipt, ['payment_receipt_id' => null]), 3819);
        $this->reject(fn () => $this->checkoutSchemaDebtEntry($receipt, ['signed_amount' => '400000', 'balance_after' => '1400000']), 3819);
        $this->reject(fn () => $this->checkoutSchemaDebtEntry($receipt, ['source_leg' => 'SALE_CREDIT']), 3819);
        $other = Customer::factory()->create();
        $this->reject(fn () => $this->checkoutSchemaDebtEntry($receipt, ['customer_id' => $other->id, 'account_id' => $this->account($other)]), 1452);
        $entry = $this->checkoutSchemaDebtEntry($receipt);
        $event = $this->checkoutSchemaCashEvent($receipt);
        $this->reject(fn () => DB::table('payment_receipts')->where('id', $receipt)->update(['status' => 'POSTED', 'cash_event_id' => $event]), 3819);
        DB::table('payment_receipts')->where('id', $receipt)->update(['status' => 'POSTED', 'cash_event_id' => $event, 'debt_entry_id' => $entry]);
        $this->assertSame($entry, PaymentReceipt::findOrFail($receipt)->debtEntry->id);
    }

    public function test_snapshot_receipt_scope_cannot_be_bypassed_by_an_anonymous_retail_customer(): void
    {
        $sale = $this->checkoutSchemaSale('RETAIL');
        $otherSale = $this->checkoutSchemaSale('RETAIL');
        $receipt = $this->checkoutSchemaReceipt(['sale_id' => $sale->id, 'sale_kind_context' => 'RETAIL', 'customer_id' => null, 'account_id' => null,
            'account_version_before' => null, 'account_version_after' => null, 'debt_before' => '0', 'debt_after' => '0']);
        $retail = ['sale_id' => $otherSale->id, 'sale_kind' => 'RETAIL', 'customer_id' => null, 'account_id' => null, 'receipt_id' => $receipt,
            'amount_tendered' => '400000', 'retained_amount' => '400000', 'paid_at_checkout' => '400000', 'debt_added_at_checkout' => '0',
            'debt_before' => '0', 'debt_after' => '0', 'account_version_before' => null, 'account_version_after' => null, 'cash_session_version_after' => 2];
        $this->reject(fn () => $this->checkoutSchemaSnapshot($retail), 1452);
        $snapshot = $this->checkoutSchemaSnapshot([...$retail, 'sale_id' => $sale->id]);
        $this->assertSame($receipt, SaleSettlementSnapshot::findOrFail($snapshot)->receipt_id);
    }

    public function test_snapshot_amounts_and_version_counters_reject_inconsistent_credit_and_cash_legs(): void
    {
        foreach ([['paid_at_checkout' => '1'], ['debt_after' => '1399999'], ['account_version_after' => 2],
            ['cash_session_version_after' => 2], ['debt_added_at_checkout' => '1', 'paid_at_checkout' => '399999',
                'debt_collection_amount' => '1', 'debt_after' => '1000000', 'retained_amount' => '400000', 'amount_tendered' => '400000', 'cash_session_version_after' => 2]] as $values) {
            $this->reject(fn () => $this->checkoutSchemaSnapshot($values), 3819);
        }
        // Wide intermediate SQL arithmetic must not reject a valid full-range
        // debt with no delta; the amount columns keep exact twenty-digit VND.
        $sale = $this->checkoutSchemaSale('WHOLESALE', '0');
        $snapshot = $this->checkoutSchemaSnapshot(['sale_id' => $sale->id, 'total_at_checkout' => '0', 'debt_added_at_checkout' => '0',
            'debt_before' => '99999999999999999999', 'debt_after' => '99999999999999999999', 'account_version_after' => 2, 'status' => 'POSTED']);
        $this->assertSame('99999999999999999999', SaleSettlementSnapshot::findOrFail($snapshot)->debt_after);
    }

    public function test_models_finalize_once_inside_a_transaction_without_mutating_receipt_or_snapshot_basis(): void
    {
        $receiptId = $this->checkoutSchemaReceipt();
        $event = $this->checkoutSchemaCashEvent($receiptId);
        $receipt = PaymentReceipt::findOrFail($receiptId);
        try {
            $receipt->update(['status' => 'POSTED', 'cash_event_id' => $event]);
            $this->fail('Finalization must require an outer transaction.');
        } catch (DomainError $error) {
            $this->assertSame('FINANCIAL_TRANSACTION_REQUIRED', $error->errorCode);
        }
        $snapshot = $this->checkoutSchemaSnapshot();
        foreach ([fn () => PaymentReceipt::findOrFail($receiptId)->update(['status' => 'POSTED', 'cash_event_id' => $event, 'notes' => 'rewritten']),
            fn () => SaleSettlementSnapshot::findOrFail($snapshot)->update(['status' => 'POSTED', 'total_at_checkout' => '1'])] as $mutation) {
            try {
                DB::transaction($mutation);
                $this->fail('Finalization must preserve its immutable basis.');
            } catch (DomainError $error) {
                $this->assertSame('FINANCIAL_HISTORY_IMMUTABLE', $error->errorCode);
            }
        }
        DB::transaction(fn () => PaymentReceipt::findOrFail($receiptId)->update(['status' => 'POSTED', 'cash_event_id' => $event]));
        $this->assertSame('POSTED', PaymentReceipt::findOrFail($receiptId)->status);
    }

    public function test_finalized_models_and_components_cannot_be_mutated_or_deleted(): void
    {
        $receipt = $this->checkoutSchemaReceipt();
        $component = $this->checkoutSchemaComponent($receipt);
        $event = $this->checkoutSchemaCashEvent($receipt);
        DB::table('payment_receipts')->where('id', $receipt)->update(['status' => 'POSTED', 'cash_event_id' => $event]);
        foreach ([fn () => PaymentReceipt::findOrFail($receipt)->update(['notes' => 'changed']),
            fn () => ReceiptComponent::findOrFail($component)->update(['amount' => '1']), fn () => PaymentReceipt::findOrFail($receipt)->delete()] as $mutation) {
            try {
                DB::transaction($mutation);
                $this->fail('Financial history must be immutable.');
            } catch (DomainError $error) {
                $this->assertSame('FINANCIAL_HISTORY_IMMUTABLE', $error->errorCode);
            }
        }
    }

    public function test_zero_total_snapshot_still_blocks_downgrade_before_any_ddl(): void
    {
        $sale = $this->checkoutSchemaSale('RETAIL', '0');
        $this->checkoutSchemaSnapshot(['sale_id' => $sale->id, 'sale_kind' => 'RETAIL', 'customer_id' => null, 'account_id' => null,
            'total_at_checkout' => '0', 'paid_at_checkout' => '0', 'debt_added_at_checkout' => '0', 'debt_before' => '0', 'debt_after' => '0',
            'account_version_before' => null, 'account_version_after' => null, 'status' => 'POSTED']);
        $before = DB::getSchemaBuilder()->getTableListing(schemaQualified: false);
        $this->assertDdlOwner();
        $migration = require database_path('migrations/payments/'.self::MIGRATION.'.php');
        try {
            $migration->down();
            $this->fail('Zero-value history still blocks downgrade.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('Refuse M09 downgrade', $error->getMessage());
        }
        $this->assertSame($before, DB::getSchemaBuilder()->getTableListing(schemaQualified: false));
        $this->assertTrue(Schema::hasColumn('cash_events', 'payment_receipt_id'));
    }

    public function test_receipt_history_blocks_downgrade_before_any_schema_statement(): void
    {
        $receipt = $this->checkoutSchemaReceipt();
        $statements = [];
        DB::listen(function (QueryExecuted $query) use (&$statements): void {
            if (preg_match('/^\s*(ALTER|CREATE|DROP|TRUNCATE|RENAME)\b/i', $query->sql)) {
                $statements[] = $query->sql;
            }
        });
        $this->assertDdlOwner();
        $migration = require database_path('migrations/payments/'.self::MIGRATION.'.php');
        try {
            $migration->down();
            $this->fail('Receipt history must block all downgrade DDL.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('Refuse M09 downgrade', $error->getMessage());
        }
        $this->assertSame([], $statements);
        $this->assertSame($receipt, PaymentReceipt::query()->sole()->id);
        $this->assertTrue(Schema::hasColumn('receivable_entries', 'sale_settlement_snapshot_id'));
    }

    public function test_empty_m09_down_up_preserves_existing_m08_money_history_and_constraints(): void
    {
        $before = DB::table('cash_events')->get()->map(fn ($row) => (array) $row)->all();
        foreach ($before as &$row) {
            unset($row['payment_receipt_id'], $row['refund_payout_id'], $row['cash_fund_movement_id']);
        }
        unset($row);
        $migration = require database_path('migrations/payments/'.self::MIGRATION.'.php');
        $b15 = require database_path('migrations/payments/2026_12_03_020000_create_settlement_corrections_tables.php');
        $m10 = require database_path('migrations/payments/2026_12_03_030000_create_return_refund_tables.php');
        $this->assertDdlOwner();
        TestSchemaLifecycle::invalidate();
        $cashCloseRecords = CashCloseSchemaCheckpoint::removeEmpty();
        try {
            // Test the M09 checkpoint after removing its empty dependent B15 schema.
            // B15's own guarded downgrade is independently covered by Corrections/SchemaTest.
            $m10->down();
            $b15->down();
            $migration->down();
            $this->assertFalse(Schema::hasTable('payment_receipts'));
            $this->assertSame($before, DB::table('cash_events')->get()->map(fn ($row) => (array) $row)->all());
            $this->assertDdlOwner();
            $migration->up();
            $this->assertTrue(Schema::hasTable('payment_receipts'));
            $this->assertSame(0, DB::table('payment_receipts')->count());
            $this->assertSame(1, DB::table('receivable_entries')->count());
            $this->assertSame(1, DB::table('cash_events')->count());
            $b15->up();
            $m10->up();
            $this->assertTrue(Schema::hasTable('settlement_correction_roots'));
            $this->assertSame(0, DB::table('settlement_corrections')->count());
        } finally {
            if (! Schema::hasTable('payment_receipts')) {
                $migration->up();
            }
            if (! Schema::hasTable('settlement_correction_roots')) {
                $b15->up();
            }
            if (! Schema::hasTable('return_financial_resolutions')) {
                $m10->up();
            }
            CashCloseSchemaCheckpoint::restore($cashCloseRecords);
            TestSchemaLifecycle::invalidate();
        }
    }
}
