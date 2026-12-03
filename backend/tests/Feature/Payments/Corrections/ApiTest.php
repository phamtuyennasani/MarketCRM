<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Corrections;

use App\Models\CustomerSiteAccount;
use App\Models\PaymentReceipt;
use App\Models\SettlementCorrection;
use PHPUnit\Framework\Attributes\DataProvider;

final class ApiTest extends CorrectionsApiTestCase
{
    public function test_amount_preview_create_approval_and_original_create_replay_use_separate_immutable_results(): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        $this->authenticateApiDevice($this->actor);
        $body = $this->requestBody($this->correctionAmountInput($receipt));
        $base = '/api/v1/payment-receipts/'.$receipt->id.'/corrections';
        $before = $this->httpDigests();
        $token = $this->postJson($base.'/preview', $body)->assertOk()->assertJsonPath('data.before.retained', '300000')
            ->assertJsonPath('data.after.retained', '200000')->json('data.preview_token');
        $this->assertSame($before, $this->httpDigests());
        $create = $this->postJson($base, [...$body, 'preview_token' => $token], ['Idempotency-Key' => 'api-correction-create'])
            ->assertOk()->assertJsonPath('status', 'PENDING_APPROVAL')->assertJsonPath('version', 1)->json();
        $this->assertSame('700000', $this->account()->balance);
        $source = SettlementCorrection::query()->findOrFail($create['correction_id']);
        $approval = $this->approvalInput($source);
        unset($approval['correction_id']);
        $decision = '/api/v1/settlement-corrections/'.$source->id;
        $approvalToken = $this->postJson($decision.'/approval-preview', $approval)->assertOk()->json('data.preview_token');
        $this->postJson($decision.'/approve', [...$approval, 'preview_token' => $approvalToken], ['Idempotency-Key' => 'api-correction-approve'])
            ->assertOk()->assertJsonPath('status', 'POSTED')->assertJsonPath('version', 2)->assertJsonPath('result_source_version', 2);
        $this->assertSame('800000', $this->account()->balance);
        $this->getJson($decision)->assertOk()->assertJsonPath('data.status', 'POSTED')
            ->assertJsonPath('data.settlement.original.retained', '300000')->assertJsonPath('data.settlement.effective.retained', '200000');
        $beforeReplay = $this->httpDigests();
        $replay = $this->postJson($base, [...$body, 'preview_token' => $token], ['Idempotency-Key' => 'api-correction-create'])->assertOk()->json();
        ksort($create, SORT_STRING);
        ksort($replay, SORT_STRING);
        $this->assertSame($create, $replay);
        $this->assertSame($beforeReplay, $this->httpDigests());
        $this->assertSame('300000', $receipt->fresh()->retained_amount);
        $this->assertLedgersReconcile();
    }

    public function test_cn32_customer_correction_creates_unpaid_obligation_without_a_payout(): void
    {
        $receipt = $this->prepareCorrectionReceipt(correctDebt: '100000');
        $this->authenticateApiDevice($this->actor);
        $base = '/api/v1/payment-receipts/'.$receipt->id.'/customer-corrections';
        $body = $this->requestBody($this->correctionCustomerInput($receipt));
        $token = $this->postJson($base.'/preview', $body)->assertOk()->assertJsonPath('data.new_refund.amount', '200000')->json('data.preview_token');
        $create = $this->postJson($base, [...$body, 'preview_token' => $token], ['Idempotency-Key' => 'cn32-api'])->assertOk()->json();
        $source = SettlementCorrection::query()->findOrFail($create['correction_id']);
        $this->approveCorrection($source);
        $this->getJson('/api/v1/payment-receipts/'.$receipt->id.'/settlement-state')->assertOk()
            ->assertJsonPath('data.original.retained', '300000')->assertJsonPath('data.effective.refund', '200000')
            ->assertJsonPath('data.refund_obligations.0.approved_amount', '200000')
            ->assertJsonPath('data.refund_obligations.0.paid_amount', '0')->assertJsonPath('data.refund_obligations.0.remaining_amount', '200000');
        $this->assertSame('1000000', $this->account()->balance);
        $this->assertSame('0', CustomerSiteAccount::query()->where('customer_id', $this->correctCustomer?->id)->sole()->balance);
        $this->assertLedgersReconcile();
    }

    #[DataProvider('invalidRequests')]
    public function test_strict_route_adapter_and_evidence_policy_reject_invalid_payload_without_any_write(string $case): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        $this->authenticateApiDevice($this->actor);
        $body = $this->requestBody($this->correctionAmountInput($receipt));
        $base = '/api/v1/payment-receipts/'.$receipt->id.'/corrections';
        $token = $this->postJson($base.'/preview', $body)->assertOk()->json('data.preview_token');
        $bad = match ($case) {
            'route receipt' => [...$body, 'receipt_id' => $receipt->id],
            'route kind' => [...$body, 'kind' => 'AMOUNT'],
            'number money' => [...$body, 'amount_tendered' => 200000],
            'string schema' => [...$body, 'schema' => '1'],
            'unknown' => [...$body, 'cash_delta' => '0'],
            'evidence' => [...$body, 'evidence_refs' => [$receipt->id]],
        };
        $before = $this->httpDigests();
        $this->postJson($base.'/preview', $bad)->assertUnprocessable();
        $this->assertSame($before, $this->httpDigests());
        $this->postJson($base, [...$bad, 'preview_token' => $token], ['Idempotency-Key' => 'invalid-'.str_replace(' ', '-', $case)])->assertUnprocessable();
        $this->assertSame($before, $this->httpDigests());
    }

    /** @return array<string,array{string}> */
    public static function invalidRequests(): array
    {
        return ['route receipt' => ['route receipt'], 'route kind' => ['route kind'], 'number money' => ['number money'],
            'string schema' => ['string schema'], 'unknown' => ['unknown'], 'evidence' => ['evidence']];
    }

    public function test_cn33_checkout_cannot_change_customer_in_preview_or_write(): void
    {
        $this->prepareCorrectionReceipt(correctDebt: '1000000');
        $sale = $this->checkout('400000');
        $receipt = PaymentReceipt::query()->findOrFail($sale['receipt_id']);
        $this->authenticateApiDevice($this->actor);
        $input = $this->correctionCustomerInput($receipt);
        $input['selected_segment_id'] = $this->effectiveReceipt($receipt)->body['segments'][0]['id'];
        $body = $this->requestBody($input);
        $before = $this->httpDigests();
        $base = '/api/v1/payment-receipts/'.$receipt->id.'/customer-corrections';
        $this->postJson($base.'/preview', $body)->assertConflict()->assertJsonPath('code', 'CHECKOUT_CUSTOMER_CORRECTION_FORBIDDEN');
        $this->postJson($base, [...$body, 'preview_token' => 'cannot-be-issued'], ['Idempotency-Key' => 'cn33-api'])->assertConflict();
        $this->assertSame($before, $this->httpDigests());
    }

    public function test_reject_is_idempotent_without_changing_effective_receipt_or_ledger(): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        $source = $this->createCorrection($this->correctionAmountInput($receipt));
        $this->authenticateApiDevice($this->actor);
        $body = ['schema' => 1, 'expected_version' => 1, 'reason' => 'Chứng cứ chưa đủ, giữ nguyên lần thu đã ghi.'];
        $base = '/api/v1/settlement-corrections/'.$source->id;
        $result = $this->postJson($base.'/reject', $body, ['Idempotency-Key' => 'reject-api'])->assertOk()->assertJsonPath('status', 'REJECTED')->json();
        $before = $this->httpDigests();
        $replay = $this->postJson($base.'/reject', $body, ['Idempotency-Key' => 'reject-api'])->assertOk()->json();
        ksort($result, SORT_STRING);
        ksort($replay, SORT_STRING);
        $this->assertSame($result, $replay);
        $this->getJson($base)->assertOk()->assertJsonPath('data.settlement.source_version', 1)->assertJsonPath('data.settlement.effective.retained', '300000');
        $this->assertSame($before, $this->httpDigests());
        $this->assertSame('700000', $this->account()->balance);
    }
}
