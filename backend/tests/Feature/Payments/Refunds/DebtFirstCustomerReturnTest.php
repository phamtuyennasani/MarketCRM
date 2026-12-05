<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Refunds;

use App\Models\CashEvent;
use App\Models\CashSession;
use App\Models\Customer;
use App\Models\CustomerSiteAccount;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Reason;
use App\Models\ReceivableCutoverBatch;
use App\Models\ReceivableEntry;
use App\Models\RefundObligation;
use App\Models\RefundPayout;
use App\Models\RequestResult;
use App\Models\ReturnFinancialResolution;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\ShiftCloseSnapshot;
use App\Models\Site;
use App\Models\SitePaymentSetting;
use App\Models\StockCount;
use App\Models\Supplier;
use App\Modules\Inventory\Actions\ApproveStockCount;
use App\Modules\Inventory\Actions\BeginStockCount;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Inventory\Actions\SaveStockCount;
use App\Modules\Inventory\Actions\SubmitStockCount;
use App\Modules\Payments\Actions\CollectDebt;
use App\Modules\Payments\Refunds\Actions\ApproveReturnResolution;
use App\Modules\Payments\Refunds\Actions\PostRefundPayout;
use App\Modules\Payments\Refunds\Queries\RefundQuery;
use App\Modules\Purchasing\Actions\PostAdminDirectReceipt;
use App\Modules\Receivables\Actions\PostOpeningReceivable;
use App\Modules\Receivables\Queries\CustomerAccountQuery;
use App\Modules\Receivables\Queries\CustomerProfileQuery;
use App\Modules\Reporting\Financial\Queries\FinancialReportQuery;
use App\Modules\Sales\Actions\PostSale;
use App\Modules\Sales\Actions\PreviewSale;
use App\Modules\Sales\Actions\PreviewSaleReturn;
use App\Modules\Sales\Actions\ReceiveSaleReturn;
use App\Modules\Sales\Actions\VoidSale;
use App\Modules\Sales\Queries\SaleDocumentQuery;
use App\Modules\Sales\Services\SaleCorrectionState;
use App\Modules\Shifts\Actions\CloseShift;
use App\Modules\Shifts\Actions\OpenShift;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use App\Support\Http\PageParameters;

class DebtFirstCustomerReturnTest extends RefundsApiTestCase
{
    public function test_partial_return_susu_when_debt_exceeds_return_cancels_debt_only_without_admin_approval_or_cash_obligation(): void
    {
        $this->prepareCheckout('300000');
        $tomato = Product::factory()->create(['code' => 'CACHUA', 'name' => 'Cà chua']);
        $this->seedExtraStock($tomato, '50.000', 'extra-tomato');

        // Original order: Su su (product 1) 5kg x 40,000 = 200,000 + Cà chua 10kg x 30,000 = 300,000 => 500,000, paid in full so D stays 300,000.
        $saleInput = [
            'site_id' => $this->site->id,
            'expected_shift_id' => $this->shift,
            'sale_kind' => 'WHOLESALE',
            'customer_id' => $this->customer->id,
            'amount_tendered' => '500000',
            'groups' => [
                ['product_id' => $this->product->id, 'total_qty' => '5.000', 'unit_price' => '40000'],
                ['product_id' => $tomato->id, 'total_qty' => '10.000', 'unit_price' => '30000'],
            ],
        ];
        $sale = Sale::query()->findOrFail(
            app(PostSale::class)->handle($this->actor, 'df-susu-sale', $this->confirmCheckout($saleInput))['document_id']
        );
        $this->assertSame('300000', $this->account()->balance);

        // Counter staff WITHOUT refund.approve permission executes the partial return of Su su (200,000).
        $staff = $this->refundActor(['sales.view', 'sales.return', 'payments.view', 'customers.view'], $this->site);
        $susuItem = $sale->items()->where('product_id', $this->product->id)->sole();
        $returnInput = [
            'site_id' => $this->site->id,
            'expected_shift_id' => $this->shift,
            'reason' => 'Khách trả riêng mặt hàng Su su do dư hàng',
            'lines' => [['sale_item_id' => $susuItem->id, 'qty' => '5.000', 'disposition' => 'SELLABLE']],
        ];
        $preview = app(PreviewSaleReturn::class)->handle($staff, $sale->id, $returnInput);
        $this->assertSame('DEBT_FIRST', $preview['debt_first_settlement']['settlement_policy']);
        $this->assertSame('200000', $preview['debt_first_settlement']['return_value']);
        $this->assertSame('300000', $preview['debt_first_settlement']['debt_before']);
        $this->assertSame('200000', $preview['debt_first_settlement']['debt_cancel_amount']);
        $this->assertSame('0', $preview['debt_first_settlement']['refund_amount']);
        $this->assertSame('100000', $preview['debt_first_settlement']['debt_after']);
        $this->assertFalse($preview['debt_first_settlement']['requires_cash_payout']);

        $cashBefore = CashSession::query()->findOrFail($this->checkoutSession->id)->posted_balance;
        $result = app(ReceiveSaleReturn::class)->handle($staff, $sale->id, 'df-susu-return', [
            ...$returnInput,
            'expected_account_version' => $preview['debt_first_settlement']['account_version'],
            'preview_token' => $preview['preview_token'],
        ]);

        $this->assertSame('DEBT_FIRST', $result['settlement']['settlement_policy']);
        $this->assertSame('SETTLED', $result['settlement']['status']);
        $this->assertSame('SETTLED', $result['effective_financial_status']);
        $this->assertSame('PENDING_REVIEW', $result['financial_status']);
        $this->assertSame('200000', $result['settlement']['return_value']);
        $this->assertSame('300000', $result['settlement']['debt_before']);
        $this->assertSame('200000', $result['settlement']['debt_cancel_amount']);
        $this->assertSame('0', $result['settlement']['refund_amount']);
        $this->assertSame('100000', $result['settlement']['debt_after']);
        $this->assertNotNull($result['settlement']['debt_entry_id']);
        $this->assertNull($result['settlement']['refund_obligation_id']);

        $this->assertSame('100000', $this->account()->balance);
        $this->assertSame($cashBefore, CashSession::query()->findOrFail($this->checkoutSession->id)->posted_balance);
        $this->assertSame(0, RefundObligation::query()->count());
        $this->assertSame(0, RefundPayout::query()->count());
        $entry = ReceivableEntry::query()->where('entry_type', 'RETURN_DEBT_CANCEL')->sole();
        $this->assertSame(['-200000', '300000', '100000', $staff->id], [$entry->signed_amount, $entry->balance_before, $entry->balance_after, $entry->actor_id]);

        // Replay returns exact identical payload and writes nothing new.
        $after = $this->rowDigests();
        $replay = app(ReceiveSaleReturn::class)->handle($staff, $sale->id, 'df-susu-return', [
            ...$returnInput,
            'expected_account_version' => $preview['debt_first_settlement']['account_version'],
            'preview_token' => $preview['preview_token'],
        ]);
        $this->assertRefundResult($result, $replay);
        $this->assertSame($after, $this->rowDigests());
        $this->assertLedgersReconcile();
    }

    public function test_public_return_status_and_recovery_follow_actual_payout_without_changing_the_immutable_stock_result(): void
    {
        $this->prepareCheckout('0');
        $sale = Sale::query()->findOrFail(app(PostSale::class)->handle($this->actor, 'status-retail-sale',
            $this->confirmCheckout($this->checkoutInput('400000', 'RETAIL')))['document_id']);
        $item = $sale->items()->orderBy('line_no')->firstOrFail();
        $this->authenticateApiDevice($this->actor);
        $input = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift, 'reason' => 'Trả hàng và chi thực tế từng phần',
            'recipient_reference' => 'Người nhận riêng tư', 'lines' => [['sale_item_id' => $item->id, 'qty' => '5.000', 'disposition' => 'SELLABLE']]];
        $preview = $this->postJson('/api/v1/sales/'.$sale->id.'/returns/preview', $input)->assertOk()->json('data');
        $body = [...$input, 'preview_token' => $preview['preview_token']];
        $posted = $this->postJson('/api/v1/sales/'.$sale->id.'/returns', $body, ['Idempotency-Key' => 'status-return'])
            ->assertOk()->assertJsonPath('financial_status', 'PENDING_REVIEW')
            ->assertJsonPath('effective_financial_status', 'APPROVED_PENDING_PAYOUT')->json();
        $claim = RequestResult::query()->where('operation', 'sales.return.receive')->where('request_key', 'status-return')->sole();
        $immutable = $claim->result_payload;
        $this->assertArrayNotHasKey('effective_financial_status', $immutable);
        $sameSettlement = fn (array $actual): bool => (new CanonicalPayload)->normalize($posted['settlement']) === (new CanonicalPayload)->normalize($actual);
        $lookup = '/api/v1/request-results?operation=sales.return.receive&request_key=status-return&site_id='.$this->site->id;
        $this->getJson($lookup)->assertOk()->assertJsonPath('settlement', $sameSettlement)
            ->assertJsonPath('effective_financial_status', 'APPROVED_PENDING_PAYOUT');

        $obligation = RefundObligation::query()->findOrFail($posted['settlement']['refund_obligation_id']);
        $intent = $this->createIntent($obligation, '60000', 'status-intent', 'STATUS-CASH');
        app(PostRefundPayout::class)->handle($this->actor, 'status-payout', $this->confirmationInput($intent, '60000'));
        $this->getJson('/api/v1/returns?site_id='.$this->site->id.'&sale_id='.$sale->id)->assertOk()
            ->assertJsonPath('data.0.financial_status', 'PENDING_REVIEW')->assertJsonPath('data.0.effective_financial_status', 'PARTIALLY_PAID');
        $this->getJson('/api/v1/returns/'.$posted['document_id'])->assertOk()
            ->assertJsonPath('data.effective_financial_status', 'PARTIALLY_PAID')
            ->assertJsonPath('data.financial_resolution.effective_financial_status', 'PARTIALLY_PAID');
        $this->getJson($lookup)->assertOk()->assertJsonPath('settlement', $sameSettlement)
            ->assertJsonPath('effective_financial_status', 'PARTIALLY_PAID');
        $this->postJson('/api/v1/sales/'.$sale->id.'/returns', $body, ['Idempotency-Key' => 'status-return'])
            ->assertOk()->assertJsonPath('settlement', $sameSettlement)->assertJsonPath('effective_financial_status', 'PARTIALLY_PAID');
        $this->assertRefundResult($immutable, $claim->fresh()->result_payload);

        $this->actor->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'customers.view')->sole());
        $this->getJson($lookup)->assertOk()->assertJsonMissingPath('settlement.recipient_reference');
        $this->postJson('/api/v1/sales/'.$sale->id.'/returns', $body, ['Idempotency-Key' => 'status-return'])
            ->assertOk()->assertJsonMissingPath('settlement.recipient_reference')->assertJsonPath('effective_financial_status', 'PARTIALLY_PAID');
        $this->assertRefundResult($immutable, $claim->fresh()->result_payload);
        $this->actor->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'payments.view')->sole());
        $this->getJson($lookup)->assertForbidden();
        $this->getJson('/api/v1/returns/'.$posted['document_id'])->assertOk()
            ->assertJsonMissingPath('data.effective_financial_status')->assertJsonMissingPath('data.financial_resolution');
    }

    public function test_debt_equal_to_return_and_partial_debt_and_zero_debt_and_retail_cases_follow_exact_formula(): void
    {
        // Case 1: D = R = 160,000 -> C = 160,000, F = 0, D_after = 0, SETTLED, no obligation.
        $this->prepareCheckout('160000');
        $sale = Sale::query()->findOrFail($this->checkout('400000', 'df-sale-1')['document_id']);
        $this->assertSame('160000', $this->account()->balance);
        $r1 = $this->receiveReturn($sale, '4', 'df-ret-equal');
        $this->assertSame(['DEBT_FIRST', 'SETTLED', '160000', '160000', '0', '160000', '0'], [
            $r1->settlement_policy, $r1->status, $r1->return_value, $r1->debt_cancel_amount, $r1->refund_amount,
            $r1->account_balance_before, $r1->account_balance_after,
        ]);
        $this->assertNull($r1->refund_obligation_id);
        $this->assertSame('0', $this->account()->balance);

        // Case 2: D = 0 wholesale -> returning remaining 4kg of first line (R = 160,000) -> C = 0, F = 160,000, NO zero debt entry!
        $entriesBefore = ReceivableEntry::query()->count();
        $r2 = $this->receiveReturn($sale, '4', 'df-ret-zero-debt');
        $this->assertSame(['DEBT_FIRST', 'APPROVED_PENDING_PAYOUT', '160000', '0', '160000', '0', '0'], [
            $r2->settlement_policy, $r2->status, $r2->return_value, $r2->debt_cancel_amount, $r2->refund_amount,
            $r2->account_balance_before, $r2->account_balance_after,
        ]);
        $this->assertNull($r2->debt_entry_id);
        $this->assertSame($entriesBefore, ReceivableEntry::query()->count());
        $this->assertNotNull($r2->refund_obligation_id);
        $ob2 = RefundObligation::query()->findOrFail($r2->refund_obligation_id);
        $this->assertSame(['160000', '0', '160000', 'APPROVED_PENDING_PAYOUT'], [$ob2->approved_amount, $ob2->paid_amount, $ob2->remaining_amount, $ob2->status]);

        // Case 3: 0 < D < R -> add 150,000 debt via partial credit sale (400,000 total, paid 250,000 -> D = 150,000), return 5kg (R = 200,000).
        // C = 150,000, F = 50,000, D_after = 0. Cash balance MUST NOT drop until actual payout!
        $sale2 = Sale::query()->findOrFail($this->checkout('250000', 'df-sale-2')['document_id']);
        $this->assertSame('150000', $this->account()->balance);
        $cashBeforeReturn = CashSession::query()->findOrFail($this->checkoutSession->id)->posted_balance;
        $r3 = $this->receiveReturn($sale2, '5', 'df-ret-partial-debt');
        $this->assertSame(['DEBT_FIRST', 'APPROVED_PENDING_PAYOUT', '200000', '150000', '50000', '150000', '0'], [
            $r3->settlement_policy, $r3->status, $r3->return_value, $r3->debt_cancel_amount, $r3->refund_amount,
            $r3->account_balance_before, $r3->account_balance_after,
        ]);
        $this->assertSame('0', $this->account()->balance);
        $this->assertSame($cashBeforeReturn, CashSession::query()->findOrFail($this->checkoutSession->id)->posted_balance);
        $ob3 = RefundObligation::query()->findOrFail($r3->refund_obligation_id);
        $this->assertSame(['50000', '0', '50000'], [$ob3->approved_amount, $ob3->paid_amount, $ob3->remaining_amount]);

        // Counter staff pays the 50,000 obligation in cash -> cash drops by 50,000, obligation becomes SETTLED, debt stays 0.
        $intent = $this->createIntent($ob3, '50000', 'df-payout-intent', 'TRA-TIEN-MAT-01');
        app(PostRefundPayout::class)->handle($this->actor, 'df-payout-post', $this->confirmationInput($intent, '50000'));
        $this->assertSame((string) ((int) $cashBeforeReturn - 50000), CashSession::query()->findOrFail($this->checkoutSession->id)->posted_balance);
        $this->assertSame('SETTLED', $ob3->fresh()->status);
        $this->assertSame('0', $this->account()->balance);
        $this->assertSame('-50000', CashEvent::query()->where('event_type', 'REFUND_PAYOUT')->sole()->signed_amount);

        // Case 4: Retail walk-in customer (D = 0) -> full cash obligation with REFERENCE beneficiary.
        $retailSale = Sale::query()->findOrFail(
            app(PostSale::class)->handle($this->actor, 'df-retail-sale', $this->confirmCheckout($this->checkoutInput('400000', 'RETAIL')))['document_id']
        );
        $retailItem = $retailSale->items()->firstOrFail();
        $retailInput = [
            'site_id' => $this->site->id,
            'expected_shift_id' => $this->shift,
            'reason' => 'Khách lẻ trả lại 2kg',
            'recipient_reference' => 'Chị Hoa - khách lẻ',
            'lines' => [['sale_item_id' => $retailItem->id, 'qty' => '2.000', 'disposition' => 'SELLABLE']],
        ];
        $retailPreview = app(PreviewSaleReturn::class)->handle($this->actor, $retailSale->id, $retailInput);
        $this->assertSame(['0', '80000', 'REFERENCE', 'Chị Hoa - khách lẻ'], [
            $retailPreview['debt_first_settlement']['debt_cancel_amount'],
            $retailPreview['debt_first_settlement']['refund_amount'],
            $retailPreview['debt_first_settlement']['beneficiary_kind'],
            $retailPreview['debt_first_settlement']['recipient_reference'],
        ]);
        $retailRes = app(ReceiveSaleReturn::class)->handle($this->actor, $retailSale->id, 'df-retail-return', [
            ...$retailInput,
            'preview_token' => $retailPreview['preview_token'],
        ]);
        $this->assertSame('80000', $retailRes['settlement']['refund_amount']);
        $this->assertSame('REFERENCE', $retailRes['settlement']['beneficiary_kind']);
        $this->assertSame('Chị Hoa - khách lẻ', $retailRes['settlement']['recipient_reference']);
        $this->assertLedgersReconcile();
    }

    public function test_fully_paid_order_offsets_debt_from_other_orders_at_same_site_but_never_crosses_sites_and_profile_aggregates_cleanly(): void
    {
        // Site A: Customer starts with 120,000 debt from prior activity.
        $this->prepareCheckout('120000');

        // Site B: Same customer has 500,000 debt at Site B!
        $siteB = Site::factory()->create(['code' => 'SAP-B', 'name' => 'Sạp B']);
        $this->actor->sites()->attach($siteB->id);
        $this->prepareSiteWithOpeningDebt($siteB, $this->customer, '500000');

        // At Site A: customer buys 5kg x 40,000 = 200,000 and pays IN FULL (200,000 cash, 0 credit on this sale).
        $fullyPaidSale = Sale::query()->findOrFail(
            app(PostSale::class)->handle($this->actor, 'df-full-paid-sale', $this->confirmCheckout($this->checkoutInput('200000', 'WHOLESALE', '5', '40000')))['document_id']
        );
        $this->assertSame('120000', $this->account()->balance);

        // Return the entire fully-paid order (R = 200,000) at Site A.
        // MUST offset 120,000 against Site A's debt (NOT capped by order credit 0!) and refund 80,000 cash.
        // MUST NOT touch Site B's 500,000 debt!
        $resolution = $this->receiveReturn($fullyPaidSale, '5', 'df-full-paid-return');
        $this->assertSame('120000', $resolution->debt_cancel_amount);
        $this->assertSame('80000', $resolution->refund_amount);
        $this->assertSame('0', $this->account()->balance);
        $siteBAccount = CustomerSiteAccount::query()->where('customer_id', $this->customer->id)->where('site_id', $siteB->id)->sole();
        $this->assertSame('500000', $siteBAccount->balance);

        // Verify CRM RefundQuery audit detail & filters.
        $refundQuery = app(RefundQuery::class);
        $list = $refundQuery->resolutions($this->actor, [
            'customer_id' => $this->customer->id,
            'settlement_policy' => 'DEBT_FIRST',
            'sale_id' => $fullyPaidSale->id,
        ], [$this->site->id, $siteB->id]);
        $this->assertSame(1, $list['meta']['total']);
        $detail = $list['data'][0];
        $this->assertSame('DEBT_FIRST', $detail['settlement_policy']);
        $this->assertSame('120000', $detail['debt_before']);
        $this->assertSame('120000', $detail['debt_cancel_amount']);
        $this->assertSame('0', $detail['debt_after']);
        $this->assertSame('80000', $detail['refund_amount']);
        $this->assertSame('0', $detail['paid_amount']);
        $this->assertSame('80000', $detail['remaining_refund_amount']);
        $this->assertSame($fullyPaidSale->code, $detail['sale_code']);
        $this->assertNotEmpty($detail['return_lines']);
        $this->assertSame($this->actor->id, $detail['creator']['id']);

        // Verify FinancialReportQuery::read('pay_refunds') separates return value, debt cancel, approved refund, actual paid, remaining.
        $report = app(FinancialReportQuery::class)->read($this->actor, 'pay_refunds', ['site_ids' => [$this->site->id]]);
        $this->assertSame('200000', $report['summary']['return_value_total']);
        $this->assertSame('120000', $report['summary']['debt_cancel_amount']);
        $this->assertSame('80000', $report['summary']['approved_amount']);
        $this->assertSame('0', $report['summary']['actual_paid_amount']);
        $this->assertSame('80000', $report['summary']['closing_remaining_amount']);

        // Verify CustomerAccountQuery enriches ledger with actor, source_code, note, and semantic label.
        $accountDetail = app(CustomerAccountQuery::class)->show($this->actor, $this->account()->id, PageParameters::fromArray(['page' => 1, 'per_page' => 20]));
        $cancelRow = collect($accountDetail['ledger']['data'])->firstWhere('entry_type', 'RETURN_DEBT_CANCEL');
        $this->assertNotNull($cancelRow);
        $this->assertSame('Cấn nợ do trả hàng', $cancelRow['entry_label']);
        $this->assertSame($resolution->code, $cancelRow['source_code']);
        $this->assertSame($this->actor->id, $cancelRow['actor']['id']);
        $this->assertSame('Khách giao trả hàng đã mua', $cancelRow['note']);

        // Verify SaleDocumentQuery::show embeds financial_resolution directly on GET /returns/{return}.
        $returnDetail = app(SaleDocumentQuery::class)->show($this->actor, 'return', $resolution->source_id);
        $this->assertNotNull($returnDetail['financial_resolution']);
        $this->assertSame($resolution->id, $returnDetail['financial_resolution']['id']);
        $this->assertSame('DEBT_FIRST', $returnDetail['financial_resolution']['settlement_policy']);
        $this->assertSame('120000', $returnDetail['financial_resolution']['debt_before']);
        $this->assertSame('120000', $returnDetail['financial_resolution']['debt_cancel_amount']);
        $this->assertSame('80000', $returnDetail['financial_resolution']['refund_amount']);
        $this->assertSame('0', $returnDetail['financial_resolution']['debt_after']);

        // Verify cross-site CustomerProfileQuery across Site A + Site B (including opening debt & adjustments).
        $profile = app(CustomerProfileQuery::class)->show($this->actor, $this->customer->id);
        $this->assertSame($this->customer->id, $profile['customer']['id']);
        $this->assertSame(2, $profile['summary']['site_count']);
        $this->assertSame(0, $profile['summary']['uninitialized_site_count']);
        $this->assertSame('620000', $profile['summary']['total_opening_debt_amount']);
        $this->assertSame('200000', $profile['summary']['total_sales_amount']);
        $this->assertSame('200000', $profile['summary']['total_return_amount']);
        $this->assertSame('120000', $profile['summary']['total_return_debt_cancel_amount']);
        $this->assertSame('80000', $profile['summary']['total_return_refund_amount']);
        $this->assertSame('200000', $profile['summary']['total_paid_at_checkout_amount']);
        $this->assertSame('0', $profile['summary']['total_adjustment_amount']);
        $this->assertSame('0', $profile['summary']['total_settlement_correction_amount']);
        $this->assertSame('500000', $profile['summary']['total_current_debt']);
        $this->assertCount(2, $profile['sites']);
        $siteARow = collect($profile['sites'])->firstWhere('site_id', $this->site->id);
        $siteBRow = collect($profile['sites'])->firstWhere('site_id', $siteB->id);
        $this->assertSame('120000', $siteARow['opening_debt_amount']);
        $this->assertSame('500000', $siteBRow['opening_debt_amount']);
        $this->assertSame('0', $siteARow['adjustment_amount']);
        $this->assertSame('0', $siteARow['settlement_correction_amount']);
        $this->assertGreaterThanOrEqual(3, $profile['ledger']['total']);
        $this->assertLedgersReconcile();
    }

    public function test_uninitialized_account_stale_debt_version_and_legacy_boundaries_are_enforced(): void
    {
        // 1. Legacy STOCK_ONLY wholesale sale for an UNINITIALIZED customer must NOT assume D = 0.
        $this->stock(['8', '30']);
        $legacyCustomer = Customer::factory()->create(['code' => 'KH-LEGACY', 'name' => 'Khách chưa khởi tạo nợ']);
        $legacySaleInput = [
            'site_id' => $this->site->id,
            'expected_shift_id' => $this->shift,
            'sale_kind' => 'WHOLESALE',
            'customer_id' => $legacyCustomer->id,
            'groups' => [['product_id' => $this->product->id, 'total_qty' => '5.000', 'unit_price' => '40000']],
        ];
        $legacyPreview = app(PreviewSale::class)->handle($this->actor, $legacySaleInput);
        $legacySale = Sale::query()->findOrFail(
            app(PostSale::class)->handle($this->actor, 'df-legacy-sale', [...$legacySaleInput, 'preview_token' => $legacyPreview['preview_token']])['document_id']
        );

        // Close legacy shift and activate payments without initializing $legacyCustomer at $this->site.
        $this->closeCount($this->approveCount($this->saveCount($this->beginCount())));
        $snapshot = ShiftCloseSnapshot::query()->where('shift_id', $this->shift)->sole();
        $now = app(Clock::class)->now();
        $this->batch = ReceivableCutoverBatch::query()->create([
            'site_id' => $this->site->id, 'code' => 'CUTOVER-UNINIT', 'state' => 'LEGACY_FROZEN', 'version' => 1,
            'proposed_cutoff_at' => $now, 'final_cutoff_at' => $now,
            'legacy_shift_id' => $this->shift, 'legacy_business_period_id' => $snapshot->business_period_id,
            'legacy_close_snapshot_id' => $snapshot->id, 'legacy_basis_fingerprint' => $snapshot->snapshot_fingerprint,
            'source_note' => 'Fixture khóa sổ', 'created_by' => $this->actor->id,
            'frozen_by' => $this->actor->id, 'frozen_at' => $now,
        ]);
        SitePaymentSetting::query()->create(['site_id' => $this->site->id, 'enabled' => false, 'cutover_batch_id' => $this->batch->id, 'version' => 1]);
        $this->opening('300000', 'df-uninit-opening');
        $this->activateFixture();
        $this->checkoutSession = $this->openCash(key: 'df-uninit-open-cash');
        $this->shift = $this->checkoutSession->shift_id;

        $legacyItem = $legacySale->items()->firstOrFail();
        try {
            app(PreviewSaleReturn::class)->handle($this->actor, $legacySale->id, [
                'site_id' => $this->site->id,
                'expected_shift_id' => $this->shift,
                'reason' => 'Thử trả hàng khi khách chưa khởi tạo nợ đầu',
                'lines' => [['sale_item_id' => $legacyItem->id, 'qty' => '2.000', 'disposition' => 'SELLABLE']],
            ]);
            $this->fail('Uninitialized wholesale account must be rejected with ACCOUNT_NOT_INITIALIZED.');
        } catch (DomainError $error) {
            $this->assertSame('ACCOUNT_NOT_INITIALIZED', $error->errorCode);
            $this->assertSame(409, $error->httpStatus);
        }

        // 2. Concurrent debt collection invalidates preview -> rejected with 409 RETURN_ACCOUNT_CHANGED / SALE_CORRECTION_CHANGED.
        $sale = Sale::query()->findOrFail($this->checkout('400000', 'df-concurrent-sale')['document_id']);
        $item = $sale->items()->orderByDesc('qty')->firstOrFail();
        $returnInput = [
            'site_id' => $this->site->id,
            'expected_shift_id' => $this->shift,
            'reason' => 'Khách trả sau khi có biến động công nợ đồng thời',
            'lines' => [['sale_item_id' => $item->id, 'qty' => '5.000', 'disposition' => 'SELLABLE']],
        ];
        $preview = app(PreviewSaleReturn::class)->handle($this->actor, $sale->id, $returnInput);
        $staleVersion = $preview['debt_first_settlement']['account_version'];

        // Concurrent debt collection reduces debt from 300,000 -> 100,000 and increments account version.
        app(CollectDebt::class)->handle($this->actor, 'df-concurrent-collect', $this->confirmCollection($this->collectionInput('200000')));

        $beforeFail = $this->rowDigests();
        try {
            app(ReceiveSaleReturn::class)->handle($this->actor, $sale->id, 'df-stale-return', [
                ...$returnInput,
                'expected_account_version' => $staleVersion,
                'preview_token' => $preview['preview_token'],
            ]);
            $this->fail('Stale debt version must be rejected.');
        } catch (DomainError $error) {
            $this->assertSame('RETURN_ACCOUNT_CHANGED', $error->errorCode);
            $this->assertSame(409, $error->httpStatus);
        }
        $this->assertSame($beforeFail, $this->rowDigests());

        // Even WITHOUT expected_account_version, stale preview token must still be rejected!
        try {
            app(ReceiveSaleReturn::class)->handle($this->actor, $sale->id, 'df-stale-return-token', [
                ...$returnInput,
                'preview_token' => $preview['preview_token'],
            ]);
            $this->fail('Stale preview token after account change must be rejected.');
        } catch (DomainError $error) {
            $this->assertSame('SALE_CORRECTION_CHANGED', $error->errorCode);
        }
        $this->assertSame($beforeFail, $this->rowDigests());

        // 3. VOID still creates PENDING_REVIEW (LEGACY_MANUAL_SPLIT) and is NOT auto-settled.
        $voidSale = Sale::query()->findOrFail($this->checkout('400000', 'df-void-sale')['document_id']);
        $void = app(VoidSale::class)->handle($this->actor, $voidSale->id, 'df-void-cmd', [
            'site_id' => $this->site->id,
            'expected_shift_id' => $this->shift,
            'reason' => 'Hủy đơn nhập nhầm chưa giao hàng',
            'confirmed_not_delivered' => true,
            'source_fingerprint' => app(SaleCorrectionState::class)->read($voidSale)['source_fingerprint'],
        ]);
        $voidResolution = ReturnFinancialResolution::query()->findOrFail($void['financial_resolution_id']);
        $this->assertSame('LEGACY_MANUAL_SPLIT', $voidResolution->settlement_policy);
        $this->assertSame('PENDING_REVIEW', $voidResolution->status);

        // 4. Re-previewing after concurrent collection succeeds with updated debt 100,000 -> C=100,000, F=100,000.
        $freshPreview = app(PreviewSaleReturn::class)->handle($this->actor, $sale->id, $returnInput);
        $this->assertSame(['100000', '100000', '100000', '0'], [
            $freshPreview['debt_first_settlement']['debt_before'],
            $freshPreview['debt_first_settlement']['debt_cancel_amount'],
            $freshPreview['debt_first_settlement']['refund_amount'],
            $freshPreview['debt_first_settlement']['debt_after'],
        ]);
        $settled = app(ReceiveSaleReturn::class)->handle($this->actor, $sale->id, 'df-fresh-return', [
            ...$returnInput,
            'expected_account_version' => $freshPreview['debt_first_settlement']['account_version'],
            'preview_token' => $freshPreview['preview_token'],
        ]);

        // ApproveReturnResolution rejects a DEBT_FIRST resolution.
        $dfRes = ReturnFinancialResolution::query()->findOrFail($settled['financial_resolution_id']);
        try {
            app(ApproveReturnResolution::class)->handle($this->actor, 'df-reject-manual-approve', [
                'schema' => 1,
                'resolution_id' => $dfRes->id,
                'expected_version' => $dfRes->version,
                'expected_shift_id' => $this->shift,
                'expected_effective_source_version' => 1,
                'expected_account_version' => $this->account()->version,
                'confirmed_remaining_paid_amount' => '400000',
                'confirmed_remaining_unpaid_amount' => '0',
                'confirmed_paid_amount' => '200000',
                'confirmed_unpaid_amount' => '0',
                'refund_amount' => '200000',
                'debt_cancel_amount' => '0',
                'reason' => 'Không được duyệt thủ công lại phiếu đã cấn nợ trước',
                'evidence_note' => 'Kiểm thử chặn duyệt thủ công phiếu DEBT_FIRST.',
                'preview_token' => 'dummy-token',
            ]);
            $this->fail('Manual approval of DEBT_FIRST resolution must fail.');
        } catch (DomainError $error) {
            $this->assertSame('RETURN_RESOLUTION_CHANGED', $error->errorCode);
            $this->assertSame(409, $error->httpStatus);
        }

        $this->assertLedgersReconcile();
    }

    private function seedExtraStock(Product $product, string $qty, string $key): void
    {
        $supplier = Supplier::factory()->create();
        app(PostAdminDirectReceipt::class)->handle($this->actor, $key.'-direct-receipt', [
            'site_id' => $this->site->id,
            'supplier_id' => $supplier->id,
            'notes' => 'Bổ sung hàng test',
            'lines' => [[
                'product_id' => $product->id,
                'accepted_qty' => $qty,
                'condition' => 'SELLABLE',
            ]],
        ]);
    }

    private function prepareSiteWithOpeningDebt(Site $site, Customer $customer, string $openingDebt): void
    {
        $saved = app(SaveOpeningBalance::class)->handle($this->actor, 'site-b-ob-save', [
            'site_id' => $site->id,
            'code' => 'OB-SAP-B',
            'opening_at' => '2026-12-01T00:00:00Z',
            'counted_total_qty' => '50.000',
            'count_confirmed' => true,
            'notes' => 'Tồn đầu sạp B',
            'lines' => [[
                'product_id' => $this->product->id,
                'lot_code' => 'LOT-SAP-B-01',
                'qty' => '50.000',
                'condition' => 'SELLABLE',
                'origin_received_at' => '2026-12-01T00:00:00Z',
                'fifo_at' => '2026-12-01T00:00:00Z',
            ]],
        ]);
        app(PostOpeningBalance::class)->handle($this->actor, 'site-b-ob-post', [
            'opening_balance_id' => $saved['document_id'],
            'version' => 1,
        ]);

        // Close a STOCK_ONLY shift on Site B so cutover has a proven legacy close snapshot.
        $legacyShift = app(OpenShift::class)->handle($this->actor, 'site-b-legacy-shift-open', [
            'site_id' => $site->id,
            'business_period_id' => $this->batch->effective_business_period_id,
        ]);
        $legacyShiftModel = Shift::query()->findOrFail($legacyShift['document_id']);
        $countRes = app(BeginStockCount::class)->handle($this->actor, 'site-b-count-begin', [
            'site_id' => $site->id,
            'expected_shift_id' => $legacyShiftModel->id,
            'version' => $legacyShiftModel->version,
        ]);
        $count = StockCount::query()->findOrFail($countRes['document_id']);
        $adjReason = Reason::factory()->create(['type' => 'ADJUSTMENT']);
        $wasteReason = Reason::factory()->create(['type' => 'WASTE']);
        $rows = [];
        foreach ($count->lines()->orderBy('line_no')->get() as $line) {
            $rows[] = ['id' => $line->id, 'actual_qty' => $line->book_qty, 'new_waste_qty' => '0',
                'adjustment_reason_id' => $adjReason->id, 'waste_reason_id' => $wasteReason->id];
        }
        app(SaveStockCount::class)->handle($this->actor, $count->id, 'site-b-count-save', ['version' => $count->version, 'lines' => $rows]);
        $count->refresh();
        app(SubmitStockCount::class)->handle($this->actor, $count->id, 'site-b-count-submit', ['version' => $count->version]);
        $count->refresh();
        app(ApproveStockCount::class)->handle($this->actor, $count->id, 'site-b-count-approve', ['version' => $count->version]);
        $count->refresh();
        app(CloseShift::class)->handle($this->actor, $legacyShiftModel->id, 'site-b-shift-close', [
            'stock_count_id' => $count->id,
            'stock_count_version' => $count->version,
            'version' => $legacyShiftModel->fresh()->version,
        ]);

        $snapshot = ShiftCloseSnapshot::query()->where('shift_id', $legacyShiftModel->id)->sole();
        $now = app(Clock::class)->now();
        $batch = ReceivableCutoverBatch::query()->create([
            'site_id' => $site->id,
            'code' => 'CUTOVER-SAP-B',
            'state' => 'LEGACY_FROZEN',
            'version' => 1,
            'proposed_cutoff_at' => $now,
            'final_cutoff_at' => $now,
            'legacy_shift_id' => $legacyShiftModel->id,
            'legacy_business_period_id' => $snapshot->business_period_id,
            'legacy_close_snapshot_id' => $snapshot->id,
            'legacy_basis_fingerprint' => $snapshot->snapshot_fingerprint,
            'source_note' => 'Fixture khóa sổ sạp B',
            'created_by' => $this->actor->id,
            'frozen_by' => $this->actor->id,
            'frozen_at' => $now,
        ]);
        SitePaymentSetting::query()->create([
            'site_id' => $site->id,
            'enabled' => false,
            'cutover_batch_id' => $batch->id,
            'version' => 1,
        ]);

        app(PostOpeningReceivable::class)->handle($this->actor, 'site-b-opening-debt', [
            'customer_id' => $customer->id,
            'site_id' => $site->id,
            'version' => 0,
            'cutover_batch_id' => $batch->id,
            'batch_version' => $batch->version,
            'cutoff_at' => $batch->final_cutoff_at->format('Y-m-d\TH:i:s.u\Z'),
            'legacy_basis_fingerprint' => $batch->legacy_basis_fingerprint,
            'opening_amount' => $openingDebt,
            'code' => 'OPENING-SAP-B',
            'source_note' => 'Nợ đầu sạp B đã đối chiếu',
        ]);
    }
}
