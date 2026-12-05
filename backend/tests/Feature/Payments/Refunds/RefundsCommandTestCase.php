<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Refunds;

use App\Models\RefundObligation;
use App\Models\RefundPayoutIntent;
use App\Models\ReturnFinancialResolution;
use App\Models\Sale;
use App\Modules\Payments\Contracts\SaleReturnFinancialBridge;
use App\Modules\Payments\Refunds\Actions\ApproveReturnResolution;
use App\Modules\Payments\Refunds\Actions\CreatePayoutIntent;
use App\Modules\Payments\Refunds\Actions\PreviewRefundPayoutIntent;
use App\Modules\Payments\Refunds\Actions\PreviewReturnResolution;
use App\Modules\Sales\Actions\PreviewSaleReturn;
use App\Modules\Sales\Actions\ReceiveSaleReturn;
use App\Support\Commands\CanonicalPayload;
use Tests\Feature\Payments\Corrections\CorrectionsCommandTestCase;
use Tests\Support\Legacy\HistoricalManualSplitReturnFixture;

/** Real stock/checkout/correction commands; no fabricated monetary decision or cash event. */
abstract class RefundsCommandTestCase extends CorrectionsCommandTestCase
{
    /** MySQL JSON object order is irrelevant; all keys, scalar types and values must remain exact.
     * @param  array<string,mixed>  $expected
     * @param  array<string,mixed>  $actual
     */
    protected function assertRefundResult(array $expected, array $actual): void
    {
        $canonical = new CanonicalPayload;
        $this->assertSame($canonical->normalize($expected), $canonical->normalize($actual));
    }

    protected function receiveReturn(Sale $sale, string $quantity = '5', string $key = 'refund-return'): ReturnFinancialResolution
    {
        $input = $this->receiveReturnInput($sale, $quantity);
        $result = app(ReceiveSaleReturn::class)->handle($this->actor, $sale->id, $key, $input);

        return ReturnFinancialResolution::query()->whereKey($result['financial_resolution_id'])->firstOrFail();
    }

    /** Seed imported pre-DEBT_FIRST history; current receiveReturn() always keeps the production policy. */
    protected function receiveHistoricalManualSplitReturn(Sale $sale, string $quantity = '5', string $key = 'refund-return'): ReturnFinancialResolution
    {
        return $this->withHistoricalManualSplitReturnFixture(fn (): ReturnFinancialResolution => $this->receiveReturn($sale, $quantity, $key));
    }

    /** The historical bridge exists only while constructing the checkpoint and is restored even after a fault. */
    protected function withHistoricalManualSplitReturnFixture(callable $seed): mixed
    {
        $abstract = SaleReturnFinancialBridge::class;
        $binding = $this->app->getBindings()[$abstract] ?? null;
        $wasShared = $this->app->isShared($abstract);
        $current = $wasShared ? $this->app->make($abstract) : null;
        $this->app->instance($abstract, $this->app->make(HistoricalManualSplitReturnFixture::class));
        try {
            return $seed();
        } finally {
            $this->app->forgetInstance($abstract);
            if ($binding !== null) {
                $this->app->bind($abstract, $binding['concrete'], $binding['shared']);
            }
            if ($wasShared) {
                $this->app->instance($abstract, $current);
            }
        }
    }

    /** @return array<string,mixed> */
    protected function receiveReturnInput(Sale $sale, string $quantity = '5'): array
    {
        $item = $sale->items()->orderBy('line_no')->firstOrFail();
        $lines = $quantity === '*'
            ? $sale->items()->orderBy('line_no')->get()->map(fn ($line): array => ['sale_item_id' => $line->id, 'qty' => $line->qty, 'disposition' => 'SELLABLE'])->all()
            : [['sale_item_id' => $item->id, 'qty' => $quantity, 'disposition' => 'SELLABLE']];
        $input = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift, 'reason' => 'Khách giao trả hàng đã mua',
            'lines' => $lines];
        $preview = app(PreviewSaleReturn::class)->handle($this->actor, $sale->id, $input);

        return [...$input, 'preview_token' => $preview['preview_token']];
    }

    /** @return array<string,mixed> */
    protected function returnApprovalInput(ReturnFinancialResolution $resolution, string $refund = '125000', string $cancel = '75000',
        string $remainingPaid = '250000', string $remainingUnpaid = '150000'): array
    {
        $hasAccount = $resolution->account_id !== null || ($resolution->basis_kind === 'LEGACY' && $resolution->customer_id !== null);

        return ['schema' => 1, 'resolution_id' => $resolution->id, 'expected_version' => $resolution->version,
            'expected_shift_id' => $this->shift, 'expected_effective_source_version' => $resolution->basis_kind === 'LEGACY' ? null : 1,
            'expected_account_version' => $hasAccount ? $this->account()->version : null,
            'confirmed_remaining_paid_amount' => $remainingPaid, 'confirmed_remaining_unpaid_amount' => $remainingUnpaid,
            'confirmed_paid_amount' => $refund, 'confirmed_unpaid_amount' => $cancel, 'refund_amount' => $refund, 'debt_cancel_amount' => $cancel,
            'reason' => 'Duyệt phần trả theo đối chiếu mua hàng và chứng cứ đã xác minh',
            'evidence_note' => 'Đối chiếu phiếu thu gốc và xác nhận khách, chỉ sử dụng căn cứ của đúng đơn/điểm.'];
    }

    protected function assertLedgersReconcile(): void
    {
        parent::assertLedgersReconcile();
        $this->artisan('crm:reconcile-refunds')->assertSuccessful();
    }

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    protected function approveReturn(array $input, string $key = 'refund-approval'): array
    {
        $preview = app(PreviewReturnResolution::class)->handle($this->actor, $input);

        return app(ApproveReturnResolution::class)->handle($this->actor, $key, [...$input, 'preview_token' => $preview['preview_token']]);
    }

    /** @return array<string,mixed> */
    protected function payoutIntentInput(RefundObligation $obligation, string $amount = '100000', string $reference = 'HANDOFF-01'): array
    {
        return ['schema' => 1, 'obligation_id' => $obligation->id, 'expected_version' => $obligation->version,
            'expected_shift_id' => $this->shift, 'amount' => $amount, 'method' => 'CASH', 'delivery_reference' => $reference];
    }

    protected function createIntent(RefundObligation $obligation, string $amount = '100000', string $key = 'refund-intent', string $reference = 'HANDOFF-01'): RefundPayoutIntent
    {
        $input = $this->payoutIntentInput($obligation, $amount, $reference);
        $preview = app(PreviewRefundPayoutIntent::class)->handle($this->actor, $input);
        $result = app(CreatePayoutIntent::class)->handle($this->actor, $key, [...$input, 'preview_token' => $preview['preview_token']]);

        return RefundPayoutIntent::query()->whereKey($result['document_id'])->firstOrFail();
    }

    /** @return array<string,mixed> */
    protected function confirmationInput(RefundPayoutIntent $intent, string $amount = '100000', bool $partial = false): array
    {
        return ['schema' => 1, 'obligation_id' => $intent->obligation_id, 'payout_intent_id' => $intent->id,
            'expected_version' => $intent->version, 'amount' => $amount, 'method' => 'CASH', 'delivery_reference' => $intent->delivery_reference,
            'confirmed_delivered' => true, 'remainder_not_delivered' => $partial,
            'remainder_reason' => $partial ? 'Khách chỉ nhận phần đã giao; phần còn lại xác nhận chưa giao.' : null];
    }
}
