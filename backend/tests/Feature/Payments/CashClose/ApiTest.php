<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\CashClose;

use App\Models\CashSource;
use App\Modules\Payments\CashClose\Actions\CreateCashFundMovement;
use App\Modules\Payments\CashClose\Actions\PreviewCashFundMovement;
use PHPUnit\Framework\Attributes\DataProvider;

final class ApiTest extends CashCloseApiTestCase
{
    public function test_receiver_only_http_partial_receipt_preserves_wallet_and_immutable_replay_and_hides_other_allocations(): void
    {
        $this->prepareCheckout();
        $receiver = $this->cashActor(['cash.handover']);
        [$handover, $line] = $this->sentHandover($receiver, '400000');
        $this->authenticateApiDevice($receiver);
        $url = '/api/v1/cash-handovers/'.$handover->id;
        $before = $this->httpDigests();
        $data = $this->getJson($url)->assertOk()->assertJsonCount(1, 'data.lines')->json('data');
        $this->assertArrayNotHasKey('counted_amount', $data);
        $this->assertArrayNotHasKey('cash_count', $data);
        $this->assertArrayNotHasKey('draft_lines', $data);
        $this->assertStringNotContainsString('500000', json_encode($data, JSON_THROW_ON_ERROR));
        $this->assertSame($before, $this->httpDigests());
        $wallet = $this->rowDigests(['cash_events', 'cash_sessions', 'receivable_entries']);
        $body = ['expected_version' => 1, 'actual_amount' => '300000', 'evidence_note' => 'Tôi đã kiểm đếm và thực nhận 300000 đồng.'];
        $received = $this->postJson('/api/v1/cash-handover-lines/'.$line->id.'/receive', $body, ['Idempotency-Key' => 'api-receive-partial'])
            ->assertOk()->assertJsonPath('operation', 'cash.handovers.receive')->json();
        $this->assertSame($wallet, $this->rowDigests(array_keys($wallet)));
        $this->assertSame('300000', CashSource::query()->whereKey($received['cash_source_id'])->firstOrFail()->confirmed_amount);
        $this->getJson($url)->assertOk()->assertJsonPath('data.lines.0.outstanding_amount', '100000')->assertJsonPath('data.receipts.0.accepted_amount', '300000');
        $before = $this->httpDigests();
        $replay = $this->postJson('/api/v1/cash-handover-lines/'.$line->id.'/receive', $body, ['Idempotency-Key' => 'api-receive-partial'])->assertOk()->json();
        $this->assertRefundResult($received, $replay);
        $this->assertSame($before, $this->httpDigests());
        $receiver->sites()->detach();
        $this->getJson($url)->assertForbidden();
    }

    #[DataProvider('invalidCountInputs')]
    public function test_http_count_adapter_rejects_untrusted_identity_money_and_versions_without_any_writes(string $case): void
    {
        $this->prepareCheckout();
        $count = $this->beginCashCount();
        $this->authenticateApiDevice($this->actor);
        $body = ['expected_version' => $count->version, 'counted_amount' => '0', 'reason' => 'Đã đếm tiền thực tế.'];
        $body = match ($case) {
            'path identity' => [...$body, 'cash_count_id' => $count->id],
            'forged cutoff' => [...$body, 'expected_amount' => '9000000'],
            'numeric money' => [...$body, 'counted_amount' => 0],
            'string version' => [...$body, 'expected_version' => '1'],
            default => [...$body, 'denominations' => [['denomination' => '1000', 'pieces' => '1']]],
        };
        $before = $this->httpDigests();
        $this->postJson('/api/v1/cash-counts/'.$count->id.'/save', $body, ['Idempotency-Key' => 'invalid-count-'.$case])->assertUnprocessable();
        $this->assertSame($before, $this->httpDigests());
    }

    /** @return array<string,array{string}> */
    public static function invalidCountInputs(): array
    {
        return ['path identity' => ['path identity'], 'forged cutoff' => ['forged cutoff'], 'numeric money' => ['numeric money'],
            'string version' => ['string version'], 'denomination mismatch' => ['denomination mismatch']];
    }

    public function test_actual_http_count_save_submit_return_and_stale_approval_keep_cutoff_frozen(): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $count = $this->beginCashCount();
        $this->authenticateApiDevice($this->actor);
        $url = '/api/v1/cash-counts/'.$count->id;
        $this->postJson($url.'/save', ['expected_version' => 1, 'counted_amount' => '490000', 'reason' => 'Thực đếm thiếu 10000 so với sổ.'], ['Idempotency-Key' => 'api-count-save'])->assertOk();
        $this->postJson($url.'/submit', ['expected_version' => 2], ['Idempotency-Key' => 'api-count-submit'])->assertOk();
        $before = $this->httpDigests();
        $this->postJson($url.'/approve', ['expected_version' => 2], ['Idempotency-Key' => 'api-stale-approve'])->assertConflict();
        $this->assertSame($before, $this->httpDigests());
        $this->postJson($url.'/return', ['expected_version' => 3, 'reason' => 'Đếm lại mệnh giá đã bỏ sót.'], ['Idempotency-Key' => 'api-count-return'])->assertOk();
        $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'DRAFT')->assertJsonPath('data.expected_amount', '500000')
            ->assertJsonPath('data.counted_amount', '490000')->assertJsonPath('data.difference_amount', '-10000')
            ->assertJsonPath('data.source_totals.retained_receipts_amount', '500000');
        $this->assertSame('500000', $count->fresh()->expected_amount);
    }

    public function test_no_count_is_materialized_by_get_and_unrelated_receiver_cannot_read_line_or_count(): void
    {
        $this->prepareCheckout();
        $this->authenticateApiDevice($this->actor);
        $before = $this->httpDigests();
        $this->getJson('/api/v1/shifts/'.$this->shift.'/cash-count')->assertOk()->assertJsonPath('data.cash_count', null);
        $this->assertSame($before, $this->httpDigests());
        $receiver = $this->cashActor(['cash.handover']);
        [$handover, $line] = $this->sentHandover($receiver);
        $unrelated = $this->cashActor(['cash.handover']);
        $this->authenticateApiDevice($unrelated);
        $before = $this->httpDigests();
        $this->getJson('/api/v1/cash-handovers/'.$handover->id)->assertForbidden();
        $this->getJson('/api/v1/cash-handover-lines/'.$line->id)->assertForbidden();
        $this->getJson('/api/v1/cash-counts/'.$handover->source_cash_count_id)->assertForbidden();
        $this->getJson('/api/v1/cash-handovers?site_id='.$this->site->id)->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame($before, $this->httpDigests());
    }

    public function test_recipient_only_remittance_partial_confirmation_uses_private_cash_token_and_no_cash_aggregate(): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $receiver = $this->cashActor(['cash.remit']);
        $input = ['schema' => 1, 'site_id' => $this->site->id, 'cash_session_id' => $this->checkoutSession->fresh()->id, 'expected_shift_id' => $this->shift,
            'expected_cash_version' => $this->checkoutSession->fresh()->version, 'recipient_id' => $receiver->id, 'amount' => '200000', 'reason' => 'Nộp tiền thực tế cho quản lý.'];
        $token = app(PreviewCashFundMovement::class)->handle($this->actor, $input)['preview_token'];
        $created = app(CreateCashFundMovement::class)->handle($this->actor, 'api-create-remittance', [...$input, 'preview_token' => $token]);
        $this->authenticateApiDevice($receiver);
        $url = '/api/v1/cash-fund-movements/'.$created['document_id'];
        $body = ['schema' => 1, 'expected_version' => 1, 'expected_shift_id' => $this->shift, 'actual_amount' => '150000',
            'remainder_not_delivered' => true, 'reason' => 'Tôi đã thực nhận 150000; phần50000 xác nhận chưa giao.'];
        $before = $this->httpDigests();
        $preview = $this->postJson($url.'/confirm-preview', $body)->assertOk()->json('data');
        foreach (['posted_balance', 'cash_balance', 'expected_cash_version', 'cash_version', 'account_id', 'source_manifest'] as $private) {
            $this->assertArrayNotHasKey($private, $preview);
        }
        $this->assertSame($before, $this->httpDigests());
        $posted = $this->postJson($url.'/confirm', [...$body, 'preview_token' => $preview['preview_token']], ['Idempotency-Key' => 'api-confirm-remittance'])
            ->assertOk()->assertJsonPath('actual_amount', '150000')->json();
        $this->getJson($url)->assertOk()->assertJsonPath('data.amount', '200000')->assertJsonPath('data.actual_amount', '150000');
        $this->assertSame('350000', $this->checkoutSession->fresh()->posted_balance);
        $before = $this->httpDigests();
        $replay = $this->postJson($url.'/confirm', [...$body, 'preview_token' => $preview['preview_token']], ['Idempotency-Key' => 'api-confirm-remittance'])->assertOk()->json();
        $this->assertRefundResult($posted, $replay);
        $this->assertSame($before, $this->httpDigests());
    }
}
