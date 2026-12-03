<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Checkout;

use App\Models\CashEvent;
use App\Models\Customer;
use App\Models\PaymentReceipt;
use App\Models\ReceiptComponent;
use App\Models\ReceivableEntry;
use App\Models\RequestResult;
use App\Models\Sale;
use App\Models\SaleSettlementSnapshot;
use App\Modules\Payments\Actions\CollectDebt;
use App\Modules\Payments\Actions\PreviewDebtCollection;
use App\Modules\Payments\Sources\PaymentSourceProof;
use App\Modules\Sales\Actions\PostSale;
use App\Modules\Sales\Actions\PreviewSale;
use App\Support\Clock\Clock;
use App\Support\Errors\DomainError;
use DateTimeImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Unit\Shared\FrozenClock;

final class CommandsTest extends CheckoutCommandTestCase
{
    public static function wholesaleAmounts(): array
    {
        // Literal business oracle: D=1,000,000 and S=400,000; no calculator generates expectations.
        return [
            'unpaid' => ['0', '0', '400000', '0', '0', '1400000', 'UNPAID'],
            'partial' => ['250000', '250000', '150000', '0', '0', '1150000', 'PARTIALLY_PAID'],
            'exact sale' => ['400000', '400000', '0', '0', '0', '1000000', 'PAID'],
            'sale then debt' => ['700000', '400000', '0', '300000', '0', '700000', 'PAID'],
            'sale debt change' => ['1500000', '400000', '0', '1000000', '100000', '0', 'PAID'],
        ];
    }

    #[DataProvider('wholesaleAmounts')]
    public function test_checkout_posts_exact_split_once_with_original_fifo_and_one_snapshot(string $tendered, string $paid,
        string $credit, string $oldPaid, string $change, string $debtAfter, string $status): void
    {
        $this->prepareCheckout();
        $accountBefore = $this->account();
        $cashBefore = $this->checkoutSession->fresh();
        $input = $this->confirmCheckout($this->checkoutInput($tendered));
        $result = app(PostSale::class)->handle($this->actor, 'checkout-oracle', $input);
        $sale = Sale::query()->findOrFail($result['document_id']);
        $snapshot = SaleSettlementSnapshot::query()->where('sale_id', $sale->id)->sole();
        $this->assertSame(['8.000', '2.000'], $sale->items()->orderBy('line_no')->pluck('qty')->all());
        $this->assertSame('400000', $sale->total_amount);
        foreach (['paid_at_checkout' => $paid, 'debt_added_at_checkout' => $credit, 'debt_collection_amount' => $oldPaid,
            'change_amount' => $change, 'debt_after' => $debtAfter, 'payment_status_at_checkout' => $status] as $field => $expected) {
            $this->assertSame($expected, $result[$field], $field);
        }
        $this->assertSame($debtAfter, $this->account()->balance);
        $this->assertSame($accountBefore->version + ($credit !== '0' || $oldPaid !== '0' ? 1 : 0), $this->account()->version);
        $this->assertSame($cashBefore->version + ($tendered !== '0' ? 1 : 0), $this->checkoutSession->fresh()->version);
        $components = [];
        if ($paid !== '0') {
            $components['CURRENT_SALE'] = $paid;
        }
        if ($oldPaid !== '0') {
            $components['DEBT_COLLECTION'] = $oldPaid;
        }
        ksort($components);
        $receipt = PaymentReceipt::query()->where('sale_id', $sale->id)->first();
        $actualComponents = $receipt === null ? [] : $receipt->components()->orderBy('kind')->pluck('amount', 'kind')->all();
        $this->assertSame($components, $actualComponents);
        $this->assertSame($tendered === '0' ? 0 : 1, CashEvent::query()->where('source_type', 'PAYMENT_RECEIPT')->count());
        $this->assertSame($credit === '0' ? 0 : 1, ReceivableEntry::query()->where('sale_settlement_snapshot_id', $snapshot->id)->count());
        $this->assertSame($oldPaid === '0' ? 0 : 1, ReceivableEntry::query()->where('source_type', 'PAYMENT_RECEIPT')->count());
        $this->assertSame($snapshot->id, app(PaymentSourceProof::class)->settlement($snapshot, 'POSTED')['source']->id);
        $beforeReplay = $this->rowDigests();
        $this->assertCommandResultSame($result, app(PostSale::class)->handle($this->actor, 'checkout-oracle', $input));
        $this->assertSame($beforeReplay, $this->rowDigests());
        $this->assertNoCashAggregate($result);
        $this->assertLedgersReconcile();
    }

    public function test_standalone_collection_reduces_aggregate_debt_without_rewriting_partial_sale_or_stock(): void
    {
        $this->prepareCheckout();
        $sale = $this->checkout();
        $frozen = $this->rowDigests(['sales', 'sale_groups', 'sale_items', 'stock_events', 'stock_movements', 'stock_balances', 'sale_settlement_snapshots']);
        $result = $this->collect('1200000');
        $this->assertSame('1150000', $result['retained_amount']);
        $this->assertSame('50000', $result['change_amount']);
        $this->assertSame('0', $result['debt_after']);
        $this->assertSame($frozen, $this->rowDigests(array_keys($frozen)));
        $snapshot = SaleSettlementSnapshot::query()->where('sale_id', $sale['document_id'])->sole();
        $this->assertSame('250000', $snapshot->paid_at_checkout);
        $this->assertSame('150000', $snapshot->debt_added_at_checkout);
        $receipt = PaymentReceipt::query()->findOrFail($result['document_id']);
        $this->assertNull($receipt->sale_id);
        $this->assertSame(['DEBT_COLLECTION' => '1150000'], $receipt->components()->pluck('amount', 'kind')->all());
        $this->assertSame('-1150000', ReceivableEntry::query()->where('payment_receipt_id', $receipt->id)->sole()->signed_amount);
        $this->assertNoCashAggregate($result);
        $this->assertLedgersReconcile();
    }

    public static function zeroSaleCases(): array
    {
        return ['wholesale pays debt' => ['WHOLESALE', '1000000', '250000', '250000', '0', '750000'],
            'wholesale no debt' => ['WHOLESALE', '0', '100000', '0', '100000', '0'],
            'retail returns everything' => ['RETAIL', '1000000', '100000', '0', '100000', '0']];
    }

    #[DataProvider('zeroSaleCases')]
    public function test_zero_price_sale_still_has_snapshot_without_zero_components(string $kind, string $debt, string $tendered,
        string $retained, string $change, string $debtAfter): void
    {
        $this->prepareCheckout($debt);
        $input = $this->confirmCheckout($this->checkoutInput($tendered, $kind, '1', '0'));
        $result = app(PostSale::class)->handle($this->actor, 'zero-price-checkout', $input);
        $this->assertSame('0', $result['total_amount']);
        $this->assertSame('PAID', $result['payment_status_at_checkout']);
        $this->assertSame($retained, $result['retained_amount']);
        $this->assertSame($change, $result['change_amount']);
        $this->assertSame($debtAfter, $result['debt_after']);
        $this->assertSame(1, SaleSettlementSnapshot::query()->count());
        $this->assertSame($retained === '0' ? 0 : 1, PaymentReceipt::query()->count());
        $this->assertSame(0, ReceiptComponent::query()->where('kind', 'CURRENT_SALE')->count());
        $this->assertSame($retained === '0' ? 0 : 1, ReceiptComponent::query()->where('kind', 'DEBT_COLLECTION')->count());
        $this->assertLedgersReconcile();
    }

    public static function noCollections(): array
    {
        return ['no debt' => ['0', '500000'], 'no cash' => ['500000', '0']];
    }

    #[DataProvider('noCollections')]
    public function test_no_collection_has_no_token_and_post_leaves_every_table_identical(string $debt, string $tendered): void
    {
        $this->prepareCheckout($debt);
        $input = $this->collectionInput($tendered);
        $before = $this->rowDigests();
        $preview = app(PreviewDebtCollection::class)->handle($this->actor, $input);
        $this->assertSame('NO_COLLECTION', $preview['status']);
        $this->assertFalse($preview['can_post']);
        $this->assertNull($preview['preview_token']);
        try {
            app(CollectDebt::class)->handle($this->actor, 'no-collection', $input);
            $this->fail('A zero collection cannot claim a successful request.');
        } catch (DomainError $error) {
            $this->assertSame('NOTHING_TO_COLLECT', $error->errorCode);
        }
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_wholesale_requires_ready_account_even_when_customer_tenders_the_full_sale_price(): void
    {
        $this->prepareCheckout();
        $input = [...$this->checkoutInput('400000'), 'customer_id' => Customer::factory()->create(['type' => 'WHOLESALE'])->id];
        $before = $this->rowDigests();
        try {
            app(PreviewSale::class)->handle($this->actor, $input);
            $this->fail('No implicit READY or zero-debt account is allowed.');
        } catch (DomainError $error) {
            $this->assertSame('ACCOUNT_NOT_INITIALIZED', $error->errorCode);
        }
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_maximum_debt_does_not_reject_a_fully_paid_new_sale_due_to_unused_intermediate_sum(): void
    {
        $this->prepareCheckout('99999999999999999999');
        $before = $this->account();
        $input = $this->confirmCheckout($this->checkoutInput('1', qty: '1', price: '1'));
        $result = app(PostSale::class)->handle($this->actor, 'maximum-debt-paid-sale', $input);
        $this->assertSame('99999999999999999999', $result['debt_after']);
        $this->assertSame($before->version, $this->account()->version);
        $this->assertSame($before->last_sequence, $this->account()->last_sequence);
        $this->assertSame('1', $this->checkoutSession->fresh()->posted_balance);
        $this->assertLedgersReconcile();
    }

    public function test_genuine_debt_overflow_fails_before_any_source_or_ledger_write(): void
    {
        $this->prepareCheckout('99999999999999999999');
        $before = $this->rowDigests();
        try {
            app(PreviewSale::class)->handle($this->actor, $this->checkoutInput('0', qty: '1', price: '1'));
            $this->fail('A stored debt balance cannot exceed DECIMAL(20,0).');
        } catch (DomainError $error) {
            $this->assertSame('PAYMENT_LIMIT_EXCEEDED', $error->errorCode);
            $this->assertSame(422, $error->httpStatus);
        }
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_committed_collection_replays_after_token_expiry_closed_readiness_and_runtime_disabled(): void
    {
        $this->prepareCheckout();
        $input = $this->confirmCollection($this->collectionInput());
        $result = app(CollectDebt::class)->handle($this->actor, 'historical-collection', $input);
        // Readiness fixture only; not evidence of the later B17 cash-close workflow.
        $closedAt = app(Clock::class)->now()->format('Y-m-d H:i:s.u');
        DB::table('shifts')->where('id', $this->shift)->update(['status' => 'CLOSED', 'closed_by' => $this->actor->id, 'closed_at' => $closedAt]);
        DB::table('cash_sessions')->where('id', $this->checkoutSession->id)->update(['state' => 'CLOSED', 'closed_by' => $this->actor->id, 'closed_at' => $closedAt]);
        config(['payments.enabled' => false]);
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-04T10:00:00Z')));
        $before = $this->rowDigests();
        $this->assertCommandResultSame($result, app(CollectDebt::class)->handle($this->actor, 'historical-collection', $input));
        $this->assertSame($before, $this->rowDigests());
        $this->assertSame(1, RequestResult::query()->where('request_key', 'historical-collection')->count());
    }

    public static function checkoutFaults(): array
    {
        return ['sale' => ['sales', 'insert', '250000'], 'item' => ['sale_items', 'insert', '250000'],
            'receipt' => ['payment_receipts', 'insert', '250000'], 'component' => ['receipt_components', 'insert', '250000'],
            'snapshot' => ['sale_settlement_snapshots', 'insert', '250000'], 'stock' => ['stock_movements', 'insert', '250000'],
            'cash event' => ['cash_events', 'insert', '250000'], 'debt entry' => ['receivable_entries', 'insert', '250000'],
            'account projection' => ['customer_site_accounts', 'update', '250000'],
            'cash projection' => ['cash_sessions', 'update', '250000'],
            'source finalize' => ['sale_settlement_snapshots', 'update', '250000'],
            'audit' => ['audit_logs', 'insert', '250000'], 'result' => ['request_results', 'update', '250000']];
    }

    #[DataProvider('checkoutFaults')]
    public function test_fault_after_real_write_rolls_back_all_tables_and_retry_replay_posts_one_complete_graph(string $table, string $verb, string $tendered): void
    {
        $this->prepareCheckout();
        $input = $this->confirmCheckout($this->checkoutInput($tendered));
        $before = $this->rowDigests();
        $reached = false;
        $armed = true;
        DB::listen(function (QueryExecuted $query) use ($table, $verb, &$armed, &$reached): void {
            if ($armed && $query->connectionName === 'mysql'
                && preg_match('/^'.preg_quote($verb, '/').'\s+(?:into\s+)?`'.preg_quote($table, '/').'`(?:\s|\()/i', $query->sql) === 1) {
                $armed = false;
                $reached = true;
                throw new RuntimeException('Injected checkout fault after persisted SQL.');
            }
        });
        try {
            app(PostSale::class)->handle($this->actor, 'checkout-atomic', $input);
            $this->fail('The intended fault must escape the outer transaction.');
        } catch (RuntimeException $error) {
            $this->assertSame('Injected checkout fault after persisted SQL.', $error->getMessage());
        } finally {
            $armed = false;
        }
        $this->assertTrue($reached, 'The specified actual SQL write was reached.');
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame($before, $this->rowDigests());
        $result = app(PostSale::class)->handle($this->actor, 'checkout-atomic', $input);
        $posted = $this->rowDigests();
        $this->assertCommandResultSame($result, app(PostSale::class)->handle($this->actor, 'checkout-atomic', $input));
        $this->assertSame($posted, $this->rowDigests());
        $this->assertSame(1, Sale::query()->count());
        $this->assertSame(1, SaleSettlementSnapshot::query()->count());
        $this->assertSame(1, PaymentReceipt::query()->count());
        $this->assertSame(1, RequestResult::query()->where('request_key', 'checkout-atomic')->count());
        $this->assertLedgersReconcile();
    }
}
