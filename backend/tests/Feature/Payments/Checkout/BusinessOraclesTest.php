<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Checkout;

use App\Models\CashEvent;
use App\Models\Lot;
use App\Models\PaymentReceipt;
use App\Models\Sale;
use App\Modules\Inventory\Actions\PostLotCostVersion;
use App\Modules\Sales\Actions\PostSale;
use App\Modules\Sales\Actions\PreviewSale;
use App\Support\Clock\Clock;
use App\Support\Errors\DomainError;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Unit\Shared\FrozenClock;

final class BusinessOraclesTest extends CheckoutCommandTestCase
{
    public function test_cn27_exact_preview_rejects_changed_debt_and_requires_confirmation_of_four_hundred_thousand_change(): void
    {
        $this->prepareCheckout();
        $input = $this->confirmCheckout($this->checkoutInput('1500000'));
        $this->collect('300000', 'cn27-competing-collection');
        $before = $this->rowDigests();
        try {
            app(PostSale::class)->handle($this->actor, 'cn27-stale-checkout', $input);
            $this->fail('The original preview must not silently change the amount returned.');
        } catch (DomainError $error) {
            $this->assertSame('SETTLEMENT_PREVIEW_STALE', $error->errorCode);
        }
        $this->assertSame($before, $this->rowDigests());
        unset($input['preview_token']);
        $preview = app(PreviewSale::class)->handle($this->actor, $input);
        $this->assertSame('700000', $preview['settlement']['debt_before']);
        $this->assertSame('400000', $preview['settlement']['change_amount']);
        $result = app(PostSale::class)->handle($this->actor, 'cn27-confirmed-checkout', [...$input, 'preview_token' => $preview['preview_token']]);
        $this->assertSame('400000', $result['change_amount']);
        $this->assertSame('0', $result['debt_after']);
        $this->assertLedgersReconcile();
    }

    public function test_cn17_checkout_replays_the_exact_original_result_after_closure_expiry_and_runtime_disable(): void
    {
        $this->prepareCheckout();
        $input = $this->confirmCheckout($this->checkoutInput());
        $result = app(PostSale::class)->handle($this->actor, 'cn17-closed-checkout', $input);
        // Readiness fixture; B17 separately verifies the public close workflow.
        $closedAt = app(Clock::class)->now()->format('Y-m-d H:i:s.u');
        DB::table('shifts')->where('id', $this->shift)->update(['status' => 'CLOSED', 'closed_by' => $this->actor->id, 'closed_at' => $closedAt]);
        DB::table('cash_sessions')->where('id', $this->checkoutSession->id)->update(['state' => 'CLOSED', 'closed_by' => $this->actor->id, 'closed_at' => $closedAt]);
        config(['payments.enabled' => false]);
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-06T10:00:00Z')));
        $before = $this->rowDigests();
        $this->assertCommandResultSame($result, app(PostSale::class)->handle($this->actor, 'cn17-closed-checkout', $input));
        $this->assertSame($before, $this->rowDigests());
        $this->assertLedgersReconcile();
    }

    public function test_cn08_cn09_repeated_standalone_payments_return_excess_and_leave_sales_and_stock_unchanged(): void
    {
        $this->prepareCheckout('1150000');
        $frozen = $this->rowDigests(['sales', 'sale_groups', 'sale_items', 'stock_events', 'stock_movements', 'stock_balances', 'sale_settlement_snapshots']);
        $first = $this->collect('500000', 'cn08-first');
        $this->assertSame('500000', $first['retained_amount']);
        $this->assertSame('650000', $first['debt_after']);
        $second = $this->collect('700000', 'cn09-second');
        $this->assertSame('650000', $second['retained_amount']);
        $this->assertSame('50000', $second['change_amount']);
        $this->assertSame('0', $second['debt_after']);
        $this->assertSame($frozen, $this->rowDigests(array_keys($frozen)));
        $this->assertSame('1150000', $this->checkoutSession->fresh()->posted_balance);
        $this->assertSame(2, PaymentReceipt::count());
        $this->assertLedgersReconcile();
    }

    public function test_cn14_revenue_and_receipt_components_have_independent_literal_totals(): void
    {
        $this->prepareCheckout('2000000');
        $input = $this->confirmCheckout($this->checkoutInput('7000000', price: '1000000'));
        $sale = app(PostSale::class)->handle($this->actor, 'cn14-sale', $input);
        $this->assertSame('10000000', $sale['total_amount']);
        $this->assertSame('7000000', $sale['paid_at_checkout']);
        $this->assertSame('3000000', $sale['debt_added_at_checkout']);
        $this->assertSame('0', $sale['debt_collection_amount']);
        $collection = $this->collect('2000000', 'cn14-collection');
        $this->assertSame('2000000', $collection['debt_collection_amount']);
        $this->assertSame('3000000', $collection['debt_after']);
        $this->assertSame('10000000', (string) Sale::sum('total_amount'));
        $this->assertSame('9000000', (string) PaymentReceipt::sum('retained_amount'));
        $this->assertSame('9000000', (string) CashEvent::where('event_type', 'CUSTOMER_RECEIPT')->sum('signed_amount'));
        $this->assertSame('9000000', $this->checkoutSession->fresh()->posted_balance);
        $this->assertLedgersReconcile();
    }

    public function test_cn15_one_am_collection_uses_the_open_shift_period_instead_of_calendar_date(): void
    {
        $this->prepareCheckout();
        // Financial fixture is the 03/12→04/12 period. 18:00 UTC is 01:00 on 04/12 locally.
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-03T18:00:00Z')));
        $before = $this->rowDigests(['sales', 'sale_groups', 'sale_items', 'sale_settlement_snapshots']);
        $result = $this->collect('100000', 'cn15-one-am');
        $receipt = PaymentReceipt::findOrFail($result['document_id']);
        $this->assertSame($this->batch->effective_business_period_id, $receipt->business_period_id);
        $this->assertSame($this->shift, $receipt->shift_id);
        $this->assertSame('2026-12-04 01:00', $receipt->received_at->setTimezone('Asia/Ho_Chi_Minh')->format('Y-m-d H:i'));
        $this->assertSame($before, $this->rowDigests(array_keys($before)));
        $this->assertLedgersReconcile();
    }

    public function test_cn21_late_cost_revision_preserves_original_sale_receipts_debt_and_cash(): void
    {
        $this->prepareCheckout();
        $this->checkout();
        $before = $this->rowDigests(['sales', 'sale_groups', 'sale_items', 'sale_settlement_snapshots', 'payment_receipts',
            'receipt_components', 'receivable_entries', 'customer_site_accounts', 'cash_events', 'cash_sessions']);
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-06T10:00:00Z')));
        $lot = Lot::findOrFail($this->lots[0]->id);
        $first = app(PostLotCostVersion::class)->handle($this->actor, $lot->id, 'cn21-late-cost', [
            'site_id' => $this->site->id, 'version' => $lot->version, 'unit_cost' => '20000', 'reason' => 'Nhà cung cấp xác nhận giá sau hai ngày.',
        ]);
        $this->assertSame('20000.0000', $first['unit_cost']);
        $lot->refresh();
        $second = app(PostLotCostVersion::class)->handle($this->actor, $lot->id, 'cn21-revised-cost', [
            'site_id' => $this->site->id, 'version' => $lot->version, 'unit_cost' => '21000', 'reason' => 'Đối chiếu lại giá nhập đã xác nhận.',
        ]);
        $this->assertSame('21000.0000', $second['unit_cost']);
        $this->assertSame($before, $this->rowDigests(array_keys($before)));
        $this->assertLedgersReconcile();
    }
}
