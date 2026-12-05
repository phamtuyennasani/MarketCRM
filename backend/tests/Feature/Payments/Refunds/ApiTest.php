<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Refunds;

use App\Models\PaymentReceipt;
use App\Models\RefundObligation;
use App\Models\RefundPayoutIntent;
use App\Models\Sale;
use App\Modules\Sales\Actions\PostSale;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;

/** Manual-approval cases import historical LEGACY_MANUAL_SPLIT checkpoints; new returns use DEBT_FIRST. */
class ApiTest extends RefundsApiTestCase
{
    public function test_actual_return_approval_reservation_and_partial_cash_confirmation_have_current_resources_and_immutable_replay(): void
    {
        $this->prepareCheckout();
        $sale = Sale::query()->whereKey($this->checkout()['document_id'])->firstOrFail();
        $resolution = $this->receiveHistoricalManualSplitReturn($sale);
        $this->authenticateApiDevice($this->actor);
        $base = '/api/v1/return-financial-resolutions/'.$resolution->id;
        $body = $this->routeBody($this->returnApprovalInput($resolution), 'resolution_id');
        $before = $this->httpDigests();
        $this->getJson($base)->assertOk()->assertJsonPath('data.status', 'PENDING_REVIEW');
        $token = $this->postJson($base.'/approval-preview', $body)->assertOk()
            ->assertJsonPath('data.decision.refund_amount', '125000')->assertJsonPath('data.decision.debt_cancel_amount', '75000')->json('data.preview_token');
        $this->assertSame($before, $this->httpDigests());
        $approved = $this->postJson($base.'/approve', [...$body, 'preview_token' => $token], ['Idempotency-Key' => 'refund-api-approve'])
            ->assertOk()->assertJsonPath('document_type', 'RETURN_FINANCIAL_RESOLUTION')->assertJsonPath('status', 'APPROVED_PENDING_PAYOUT')->json();
        $obligation = RefundObligation::query()->whereKey($approved['refund_obligation_id'])->firstOrFail();
        $obligationUrl = '/api/v1/refund-obligations/'.$obligation->id;
        $intentBody = $this->routeBody($this->payoutIntentInput($obligation), 'obligation_id');
        $before = $this->httpDigests();
        $intentToken = $this->postJson($obligationUrl.'/payout-intents/preview', $intentBody)->assertOk()
            ->assertJsonPath('data.proposed_amount', '100000')->json('data.preview_token');
        $this->assertSame($before, $this->httpDigests());
        $created = $this->postJson($obligationUrl.'/payout-intents', [...$intentBody, 'preview_token' => $intentToken], ['Idempotency-Key' => 'refund-api-intent'])
            ->assertOk()->assertJsonPath('status', 'PENDING_CONFIRMATION')->json();
        $intent = RefundPayoutIntent::query()->whereKey($created['document_id'])->firstOrFail();
        $this->getJson($obligationUrl)->assertOk()->assertJsonPath('data.paid_amount', '0')
            ->assertJsonPath('data.reserved_amount', '100000')->assertJsonPath('data.available_amount', '25000');
        $intentUrl = $obligationUrl.'/payout-intents/'.$intent->id;
        $postBody = $this->routeBody($this->confirmationInput($intent, '60000', true), 'obligation_id', 'payout_intent_id');
        $posted = $this->postJson($intentUrl.'/confirm', $postBody, ['Idempotency-Key' => 'refund-api-confirm'])->assertOk()
            ->assertJsonPath('document_type', 'REFUND_PAYOUT')->assertJsonPath('amount', '60000')->json();
        $this->getJson($intentUrl)->assertOk()->assertJsonPath('data.amount', '100000')->assertJsonPath('data.payout.amount', '60000')
            ->assertJsonPath('data.payout.remainder_not_delivered', true)->assertJsonPath('data.obligation.available_amount', '65000');
        $this->getJson($base)->assertOk()->assertJsonPath('data.status', 'APPROVED_PENDING_PAYOUT')
            ->assertJsonPath('data.effective_financial_status', 'PARTIALLY_PAID')->assertJsonPath('data.obligation.paid_amount', '60000');
        $before = $this->httpDigests();
        $replay = $this->postJson($intentUrl.'/confirm', $postBody, ['Idempotency-Key' => 'refund-api-confirm'])->assertOk()->json();
        $this->assertRefundResult($posted, $replay);
        $this->assertSame($before, $this->httpDigests());
        $this->assertSame('1075000', $this->account()->balance);
    }

    #[DataProvider('invalidApprovals')]
    public function test_strict_http_approval_adapter_rejects_path_claims_and_untrusted_facts_without_writes(string $case): void
    {
        $this->prepareCheckout();
        $sale = Sale::query()->whereKey($this->checkout()['document_id'])->firstOrFail();
        $resolution = $this->receiveHistoricalManualSplitReturn($sale);
        $this->authenticateApiDevice($this->actor);
        $base = '/api/v1/return-financial-resolutions/'.$resolution->id;
        $body = $this->routeBody($this->returnApprovalInput($resolution), 'resolution_id');
        $bad = match ($case) {
            'matching path identity' => [...$body, 'resolution_id' => $resolution->id],
            'forged balance' => [...$body, 'account_balance' => '9999999'],
            'number money' => [...$body, 'refund_amount' => 125000],
            'string version' => [...$body, 'expected_version' => '1'],
            'string schema' => [...$body, 'schema' => '1'],
            'preview token on preview' => [...$body, 'preview_token' => 'unexpected'],
            default => throw new LogicException('Unknown invalid approval fixture.'),
        };
        $before = $this->httpDigests();
        $this->postJson($base.'/approval-preview', $bad)->assertUnprocessable();
        $this->assertSame($before, $this->httpDigests());
    }

    /** @return array<string,array{string}> */
    public static function invalidApprovals(): array
    {
        return ['matching path identity' => ['matching path identity'], 'forged balance' => ['forged balance'],
            'number money' => ['number money'], 'string version' => ['string version'], 'string schema' => ['string schema'],
            'preview token on preview' => ['preview token on preview']];
    }

    public function test_payments_read_does_not_grant_customer_account_or_cash_details_and_same_customer_at_another_site_cannot_read(): void
    {
        $this->prepareCheckout();
        $sale = Sale::query()->whereKey($this->checkout()['document_id'])->firstOrFail();
        $resolution = $this->receiveHistoricalManualSplitReturn($sale);
        $this->approveReturn($this->returnApprovalInput($resolution));
        $reader = $this->refundActor(['payments.view']);
        $this->authenticateApiDevice($reader);
        $body = $this->getJson('/api/v1/return-financial-resolutions/'.$resolution->id)->assertOk()
            ->assertJsonPath('data.current_account', null)->assertJsonPath('data.refund_amount', '125000')->json('data');
        $this->assertArrayNotHasKey('customer_id', $body);
        $this->assertArrayNotHasKey('account_balance_before', $body);
        $this->assertArrayNotHasKey('sale_id', $body);
        $this->assertArrayNotHasKey('source_id', $body);
        $this->assertArrayNotHasKey('quantities', $body);
        $this->assertArrayNotHasKey('evidence_receipts', $body);
        $this->assertArrayNotHasKey('posting_cash_session_id', $body);
        $this->assertSame(['beneficiary_kind' => 'CUSTOMER'], $body['obligation']['recipient']);
        $this->assertStringNotContainsString($this->customer->id, json_encode($body, JSON_THROW_ON_ERROR));
        $reader->sites()->detach();
        $this->getJson('/api/v1/return-financial-resolutions/'.$resolution->id)->assertForbidden();
    }

    public function test_cancel_requires_physical_non_delivery_releases_reservation_once_and_blocks_later_confirmation(): void
    {
        $this->prepareCheckout();
        $sale = Sale::query()->whereKey($this->checkout()['document_id'])->firstOrFail();
        $resolution = $this->receiveHistoricalManualSplitReturn($sale);
        $approved = $this->approveReturn($this->returnApprovalInput($resolution));
        $obligation = RefundObligation::query()->whereKey($approved['refund_obligation_id'])->firstOrFail();
        $intent = $this->createIntent($obligation);
        $this->authenticateApiDevice($this->actor);
        $url = '/api/v1/refund-obligations/'.$obligation->id.'/payout-intents/'.$intent->id;
        $body = ['schema' => 1, 'expected_version' => 1, 'confirmed_not_delivered' => true,
            'reason' => 'Đã đối chiếu tại quầy, xác nhận chưa giao tiền ở lần chi này.'];
        $before = $this->httpDigests();
        $this->postJson($url.'/cancel', [...$body, 'confirmed_not_delivered' => false], ['Idempotency-Key' => 'cancel-unconfirmed'])
            ->assertUnprocessable();
        $this->assertSame($before, $this->httpDigests());
        $cancelled = $this->postJson($url.'/cancel', $body, ['Idempotency-Key' => 'cancel-confirmed'])
            ->assertOk()->assertJsonPath('status', 'CANCELLED')->json();
        $this->getJson('/api/v1/refund-obligations/'.$obligation->id)->assertOk()->assertJsonPath('data.paid_amount', '0')
            ->assertJsonPath('data.reserved_amount', '0')->assertJsonPath('data.available_amount', '125000');
        $before = $this->httpDigests();
        $replay = $this->postJson($url.'/cancel', $body, ['Idempotency-Key' => 'cancel-confirmed'])->assertOk()->json();
        $this->assertRefundResult($cancelled, $replay);
        $this->assertSame($before, $this->httpDigests());
        $confirm = $this->routeBody($this->confirmationInput($intent), 'obligation_id', 'payout_intent_id');
        $this->postJson($url.'/confirm', $confirm, ['Idempotency-Key' => 'confirm-cancelled'])->assertConflict();
        $this->assertCommandResultSame($before, $this->httpDigests());
        $this->assertDatabaseCount('refund_payouts', 0);
    }

    public function test_intervening_real_collection_makes_approval_preview_stale_without_persisting_a_claim_or_decision(): void
    {
        $this->prepareCheckout();
        $sale = Sale::query()->whereKey($this->checkout()['document_id'])->firstOrFail();
        $resolution = $this->receiveHistoricalManualSplitReturn($sale);
        $this->authenticateApiDevice($this->actor);
        $url = '/api/v1/return-financial-resolutions/'.$resolution->id;
        $body = $this->routeBody($this->returnApprovalInput($resolution), 'resolution_id');
        $token = $this->postJson($url.'/approval-preview', $body)->assertOk()->json('data.preview_token');
        $this->collect('10000', 'api-stale-intervening-collection');
        $before = $this->httpDigests();
        $this->postJson($url.'/approve', [...$body, 'preview_token' => $token], ['Idempotency-Key' => 'api-stale-approval'])
            ->assertConflict();
        $this->assertSame($before, $this->httpDigests());
        $this->assertSame('PENDING_REVIEW', $resolution->fresh()->status);
        $fresh = $this->routeBody($this->returnApprovalInput($resolution), 'resolution_id');
        $this->postJson($url.'/approval-preview', $fresh)->assertOk()->assertJsonPath('data.decision.refund_amount', '125000');
        $this->assertSame($before, $this->httpDigests());
    }

    public function test_b15_receipt_and_sale_show_current_partial_payout_without_mutating_original_creation_proof(): void
    {
        $this->prepareCheckout();
        $sale = app(PostSale::class)->handle($this->actor, 'api-b15-retail', $this->confirmCheckout($this->checkoutInput('400000', 'RETAIL')));
        $receipt = PaymentReceipt::query()->whereKey($sale['receipt_id'])->firstOrFail();
        $correction = $this->createCorrection([...$this->correctionAmountInput($receipt, '500000'),
            'recipient_reference' => 'Khách nhận tiền đã được đối chiếu tại quầy.']);
        $this->approveCorrection($correction);
        $creation = $this->effectiveReceipt($receipt);
        $manifest = $correction->fresh()->after_manifest;
        $obligation = RefundObligation::query()->sole();
        $intent = $this->createIntent($obligation, '100000');
        $this->authenticateApiDevice($this->actor);
        $body = $this->routeBody($this->confirmationInput($intent, '60000', true), 'obligation_id', 'payout_intent_id');
        $this->postJson('/api/v1/refund-obligations/'.$obligation->id.'/payout-intents/'.$intent->id.'/confirm', $body,
            ['Idempotency-Key' => 'api-b15-partial'])->assertOk()->assertJsonPath('amount', '60000');
        $before = $this->httpDigests();
        $state = $this->getJson('/api/v1/payment-receipts/'.$receipt->id.'/settlement-state')->assertOk()
            ->assertJsonPath('data.refund_obligations.0.paid_amount', '60000')
            ->assertJsonPath('data.refund_obligations.0.remaining_amount', '40000')
            ->assertJsonPath('data.refund_obligations.0.reserved_amount', '0');
        $this->getJson('/api/v1/sales/'.$sale['document_id'])->assertOk()
            ->assertJsonPath('data.settlement.refund_obligations.0.paid_amount', '60000');
        $this->assertSame('100000', $state->json('data.refund_obligations.0.approved_amount'));
        $current = $this->effectiveReceipt($receipt);
        $this->assertSame($creation->fingerprint, $current->fingerprint);
        $this->assertCommandResultSame($creation->body, $current->body);
        $this->assertCommandResultSame($manifest, $correction->fresh()->after_manifest);
        $this->assertSame($before, $this->httpDigests());
    }
}
