<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Corrections;

use App\Models\PaymentReceipt;
use App\Modules\Payments\Corrections\Queries\SettlementCorrectionQuery;
use App\Modules\Sales\Queries\SaleQuery;

final class AcceptanceTest extends CorrectionsCommandTestCase
{
    public function test_cn59_pending_revision_keeps_original_partial_checkout_and_latest_approved_state_after_debt_is_collected(): void
    {
        $this->prepareCorrectionReceipt();
        $sale = $this->checkout('250000', 'cn59-partial-sale');
        $receipt = PaymentReceipt::query()->whereKey($sale['receipt_id'])->firstOrFail();
        $this->collect('850000', 'cn59-collect-aggregate');
        $this->assertSame('0', $this->account()->balance);

        $approved = $this->createCorrection($this->correctionAmountInput($receipt, '200000'), 'cn59-approved-request');
        $this->approveCorrection($approved, 'cn59-approve');
        $this->assertSame('50000', $this->account()->balance);
        $this->collect('50000', 'cn59-collect-after-correction');
        $pending = $this->createCorrection($this->correctionAmountInput($receipt, '190000'), 'cn59-pending-request');
        $beforeRead = $this->rowDigests();

        $detail = app(SaleQuery::class)->show($this->actor, $sale['document_id']);
        $this->assertSame('PARTIALLY_PAID', $detail['payment_status_at_checkout']);
        $this->assertSame('250000', $detail['paid_at_checkout']);
        $this->assertSame('150000', $detail['debt_added_at_checkout']);
        $this->assertSame('250000', $detail['settlement']['original']['paid']);
        $this->assertSame('200000', $detail['settlement']['effective']['paid']);
        $this->assertSame(2, $detail['settlement']['source_version']);
        $this->assertSame($approved->id, $detail['settlement']['latest_correction_id']);

        $request = app(SettlementCorrectionQuery::class)->show($this->actor, $pending->id);
        $this->assertSame('PENDING_APPROVAL', $request['status']);
        $this->assertSame('200000', $request['before']['paid']);
        $this->assertNull($request['after']);
        $this->assertSame('190000', $request['proposed']['amount_tendered']);
        $this->assertSame('250000', $request['settlement']['original']['paid']);
        $this->assertSame('200000', $request['settlement']['effective']['paid']);
        $this->assertSame(2, $request['settlement']['source_version']);
        $this->assertSame('0', $this->account()->balance);
        $this->assertSame($beforeRead, $this->rowDigests());
        $this->assertLedgersReconcile();
    }
}
