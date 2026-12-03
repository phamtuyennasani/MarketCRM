<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Refunds;

use App\Models\RefundObligation;
use App\Models\Sale;
use App\Models\Site;
use App\Modules\Payments\Refunds\Actions\CancelPayoutIntent;
use App\Modules\Payments\Refunds\Actions\PostRefundPayout;
use App\Modules\Payments\Refunds\Queries\RefundQuery;
use App\Modules\Sales\Actions\VoidSale;
use App\Modules\Sales\Queries\SaleQuery;
use App\Modules\Sales\Services\SaleCorrectionState;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

class QueryTest extends RefundsApiTestCase
{
    public function test_sale_readiness_exposes_cash_return_and_void_but_price_stays_stock_only_and_runtime_disable_blocks_new_writes(): void
    {
        $this->prepareCheckout();
        $sale = Sale::query()->whereKey($this->checkout()['document_id'])->firstOrFail();
        $query = app(SaleQuery::class);
        $before = $this->rowDigests();
        $entry = $query->show($this->actor, $sale->id);
        $this->assertTrue($entry['permissions']['return']);
        $this->assertTrue($entry['permissions']['void']);
        $this->assertFalse($entry['permissions']['prices_correct']);
        config(['payments.enabled' => false]);
        $disabled = $query->show($this->actor, $sale->id);
        $this->assertFalse($disabled['permissions']['return']);
        $this->assertFalse($disabled['permissions']['void']);
        $this->assertSame('PARTIALLY_PAID', $disabled['payment_status_at_checkout']);
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_sale_return_history_uses_current_financial_status_and_keeps_original_checkout_snapshot(): void
    {
        $this->prepareCheckout();
        $sale = Sale::query()->whereKey($this->checkout()['document_id'])->firstOrFail();
        $resolution = $this->receiveReturn($sale);
        $key = 'RETURN|'.$resolution->source_id;
        $query = app(SaleQuery::class);
        $pending = $query->show($this->actor, $sale->id);
        $this->assertSame('PENDING_REVIEW', $pending['financial_resolutions'][$key]['effective_financial_status']);
        $result = $this->approveReturn($this->returnApprovalInput($resolution));
        $obligation = RefundObligation::query()->whereKey($result['refund_obligation_id'])->firstOrFail();
        $intent = $this->createIntent($obligation);
        app(PostRefundPayout::class)->handle($this->actor, 'query-current-partial', $this->confirmationInput($intent, '60000', true));
        $before = $this->rowDigests();
        $current = $query->show($this->actor, $sale->id);
        $this->assertSame('PARTIALLY_PAID', $current['financial_resolutions'][$key]['effective_financial_status']);
        $this->assertSame('APPROVED_PENDING_PAYOUT', $current['financial_resolutions'][$key]['status']);
        $this->assertSame('PARTIALLY_PAID', $current['payment_status_at_checkout']);
        $this->assertSame('400000', $current['total_amount']);
        $this->assertSame('250000', $current['settlement']['original']['amount_tendered']);
        $this->assertSame('60000', app(RefundQuery::class)->resolution($this->actor, $resolution->id)['obligation']['paid_amount']);
        $this->assertSame($before, $this->rowDigests());
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $this->get('/crm/sales/'.$sale->id)->assertOk()->assertSee('Đã hoàn một phần')
            ->assertSee(route('crm.return-financial-resolutions.show', $resolution->id));
    }

    public function test_cash_void_registration_context_and_original_sale_link_are_read_only_and_use_fixed_void_source(): void
    {
        $this->prepareCheckout();
        $sale = Sale::query()->whereKey($this->checkout()['document_id'])->firstOrFail();
        $void = app(VoidSale::class)->handle($this->actor, $sale->id, 'query-void', ['site_id' => $this->site->id,
            'expected_shift_id' => $this->shift, 'reason' => 'Đơn nhập nhầm, xác nhận hàng chưa giao.', 'confirmed_not_delivered' => true,
            'source_fingerprint' => app(SaleCorrectionState::class)->read($sale)['source_fingerprint']]);
        $before = $this->rowDigests();
        $context = app(RefundQuery::class)->registration($this->actor, 'VOID', $void['document_id']);
        $this->assertSame($void['financial_resolution_id'], $context['resolution_id']);
        $entry = app(SaleQuery::class)->show($this->actor, $sale->id);
        $this->assertSame('PENDING_REVIEW', $entry['financial_resolutions']['VOID|'.$void['document_id']]['effective_financial_status']);
        $this->assertSame(['source_received_qty' => '10.000', 'sale_received_qty' => '10.000', 'sale_remaining_returnable_qty' => '0.000'],
            app(RefundQuery::class)->resolution($this->actor, $void['financial_resolution_id'])['quantities']);
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $this->get('/crm/sale-corrections/'.$void['document_id'].'/financial-resolution/create')->assertOk()->assertSee('Nguồn đã có hồ sơ tài chính');
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_foreign_scope_is_rejected_before_private_source_proof_and_bounded_history_does_not_hide_exact_intent_payout(): void
    {
        $this->prepareCheckout();
        $sale = Sale::query()->whereKey($this->checkout()['document_id'])->firstOrFail();
        $resolution = $this->receiveReturn($sale);
        $result = $this->approveReturn($this->returnApprovalInput($resolution));
        $obligation = RefundObligation::query()->whereKey($result['refund_obligation_id'])->firstOrFail();
        $first = $this->createIntent($obligation, '20000', 'query-first-intent', 'FIRST');
        app(CancelPayoutIntent::class)->handle($this->actor, 'query-first-cancel', ['schema' => 1, 'payout_intent_id' => $first->id,
            'expected_version' => 1, 'confirmed_not_delivered' => true, 'reason' => 'Đã xác minh lần đầu chưa giao.']);
        $second = $this->createIntent($obligation->fresh(), '20000', 'query-second-intent', 'SECOND');
        app(PostRefundPayout::class)->handle($this->actor, 'query-second-post', $this->confirmationInput($second, '10000', true));
        $query = app(RefundQuery::class);
        $page = $query->obligation($this->actor, $obligation->id, ['page' => 2, 'per_page' => 1]);
        $this->assertCount(1, $page['intents']);
        $this->assertSame(2, $page['intents_meta']['total']);
        $this->assertSame('10000', $query->intent($this->actor, $obligation->id, $second->id)['payout']['amount']);
        $reader = $this->refundActor(['payments.view'], Site::factory()->create());
        $queries = [];
        DB::listen(static function (QueryExecuted $event) use (&$queries): void {
            if ($event->connectionName === 'mysql_report') {
                $queries[] = strtolower($event->sql);
            }
        });
        $before = $this->rowDigests();
        try {
            $query->resolution($reader, $resolution->id);
            $this->fail('The foreign scope must be rejected before reading its financial proof.');
        } catch (AuthorizationException) {
            $this->assertCount(1, $queries);
            $this->assertStringContainsString('select `id`, `site_id` from `return_financial_resolutions`', $queries[0]);
            $this->assertStringNotContainsString('manifest', implode(' ', $queries));
        }
        $this->assertSame($before, $this->rowDigests());
        $this->assertSame(0, DB::connection('mysql_report')->transactionLevel());
    }
}
