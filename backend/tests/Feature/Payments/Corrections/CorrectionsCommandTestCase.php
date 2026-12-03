<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Corrections;

use App\Models\Customer;
use App\Models\PaymentReceipt;
use App\Models\SettlementCorrection;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Corrections\Actions\ApproveSettlementCorrection;
use App\Modules\Payments\Corrections\Actions\CreateSettlementCorrection;
use App\Modules\Payments\Corrections\Actions\PreviewCorrectionApproval;
use App\Modules\Payments\Corrections\Actions\PreviewSettlementCorrection;
use App\Modules\Payments\Corrections\Data\EffectiveReceiptSnapshot;
use App\Modules\Payments\Corrections\Services\EffectiveReceiptState;
use App\Modules\Receivables\Actions\PostOpeningReceivable;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Support\Clock\Clock;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Payments\Checkout\CheckoutCommandTestCase;

abstract class CorrectionsCommandTestCase extends CheckoutCommandTestCase
{
    protected ?Customer $correctCustomer = null;

    /** Real B13 opening and B14 collection, no fabricated correction approval. */
    protected function prepareCorrectionReceipt(string $debt = '1000000', string $received = '300000', ?string $correctDebt = null): PaymentReceipt
    {
        if ($correctDebt !== null) {
            $this->correctCustomer = Customer::factory()->create();
        }
        $this->frozen();
        $this->opening($debt, 'correction-opening-wrong');
        if ($this->correctCustomer !== null) {
            app(PostOpeningReceivable::class)->handle($this->actor, 'correction-opening-correct', [
                ...$this->openingInput($correctDebt ?? '0', $this->correctCustomer), 'code' => 'OPENING-CORRECT',
            ]);
        }
        $this->activateFixture();
        $this->checkoutSession = $this->openCash(key: 'correction-cash-open');
        $this->shift = $this->checkoutSession->shift_id;
        $result = $this->collect($received, 'correction-original-collection');

        return PaymentReceipt::query()->whereKey($result['receipt_id'])->firstOrFail();
    }

    protected function effectiveReceipt(PaymentReceipt $receipt): EffectiveReceiptSnapshot
    {
        return app(ReadSnapshot::class)->run(fn () => app(EffectiveReceiptState::class)->read($receipt->id));
    }

    /** @return array<string,mixed> */
    protected function correctionAmountInput(PaymentReceipt $receipt, string $amount = '200000'): array
    {
        $state = $this->effectiveReceipt($receipt);

        return ['schema' => 1, 'kind' => 'AMOUNT', 'receipt_id' => $receipt->id,
            'expected_source_version' => $state->body['source_version'], 'expected_shift_id' => $this->shift,
            'selected_segment_id' => $receipt->kind === 'CHECKOUT' ? null : ($state->body['segments'][0]['id'] ?? null),
            'reason' => 'Đối chiếu chứng cứ, xác minh lại số tiền thực nhận ở lần thu gốc.', 'evidence_refs' => [],
            'amount_tendered' => $amount, 'actual_historical_change' => '0', 'recipient_reference' => null];
    }

    /** @return array<string,mixed> */
    protected function correctionCustomerInput(PaymentReceipt $receipt, string $amount = '300000'): array
    {
        $input = $this->correctionAmountInput($receipt);
        unset($input['amount_tendered'], $input['actual_historical_change'], $input['recipient_reference']);

        return [...$input, 'kind' => 'CUSTOMER', 'correct_customer_id' => $this->correctCustomer?->id, 'correction_amount' => $amount];
    }

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    protected function confirmCorrection(array $input): array
    {
        $preview = app(PreviewSettlementCorrection::class)->handle($this->actor, $input);

        return [...$input, 'preview_token' => $preview['preview_token']];
    }

    /** @param array<string,mixed> $input */
    protected function createCorrection(array $input, string $key = 'correction-request'): SettlementCorrection
    {
        $result = app(CreateSettlementCorrection::class)->handle($this->actor, $key, $this->confirmCorrection($input));

        return SettlementCorrection::query()->whereKey($result['correction_id'])->firstOrFail();
    }

    /** @return array<string,mixed> */
    protected function approvalInput(SettlementCorrection $source): array
    {
        return ['schema' => 1, 'correction_id' => $source->id, 'expected_version' => $source->version,
            'expected_source_version' => $source->source_version, 'expected_shift_id' => $this->shift];
    }

    /** @return array<string,mixed> */
    protected function confirmCorrectionApproval(SettlementCorrection $source): array
    {
        $input = $this->approvalInput($source);
        $preview = app(PreviewCorrectionApproval::class)->handle($this->actor, $input);

        return [...$input, 'preview_token' => $preview['preview_token']];
    }

    /** @return array<string,mixed> */
    protected function approveCorrection(SettlementCorrection $source, string $key = 'correction-approval'): array
    {
        return app(ApproveSettlementCorrection::class)->handle($this->actor, $key, $this->confirmCorrectionApproval($source));
    }

    /** Readiness fixture only. The real money-count/close/handover workflow is B17. */
    protected function closeOriginAndOpenNextCashFixture(): void
    {
        $closedAt = app(Clock::class)->now()->format('Y-m-d H:i:s.u');
        DB::table('shifts')->where('id', $this->shift)->update(['status' => 'CLOSED', 'closed_by' => $this->actor->id, 'closed_at' => $closedAt]);
        DB::table('cash_sessions')->where('id', $this->checkoutSession->id)->update(['state' => 'CLOSED', 'closed_by' => $this->actor->id, 'closed_at' => $closedAt]);
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'correction-next-period-create', ['start_date' => '2026-12-05', 'end_date' => '2026-12-06']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'correction-next-period-activate', ['business_period_id' => $period['document_id'], 'version' => 1]);
        $this->batch->effective_business_period_id = $period['document_id'];
        $this->checkoutSession = $this->openCash(key: 'correction-next-cash-open');
        $this->shift = $this->checkoutSession->shift_id;
    }

    protected function assertLedgersReconcile(): void
    {
        parent::assertLedgersReconcile();
        $this->artisan('crm:reconcile-settlement-corrections')->assertSuccessful();
        $this->assertSame(0, DB::table('settlement_corrections')->where('status', 'POSTING')->count());
        $this->assertSame(0, DB::table('settlement_correction_segments')->where('status', 'POSTING')->count());
    }
}
