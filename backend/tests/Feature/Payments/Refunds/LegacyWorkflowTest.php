<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Refunds;

use App\Models\ReceivableCutoverBatch;
use App\Models\ReceivableEntry;
use App\Models\ReturnFinancialResolution;
use App\Models\Sale;
use App\Models\ShiftCloseSnapshot;
use App\Models\SitePaymentSetting;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Refunds\Actions\PreviewReturnResolution;
use App\Modules\Payments\Refunds\Actions\RegisterReturnResolution;
use App\Modules\Payments\Refunds\Services\ReturnFinancialState;
use App\Modules\Sales\Actions\ReceiveSaleReturn;
use App\Support\Clock\Clock;

/** Actual pre-cutover stock history plus typed opening; B19 activation metadata remains a fixture. */
final class LegacyWorkflowTest extends RefundsCommandTestCase
{
    /** @return array{Sale,list<array<string,mixed>>} */
    private function legacy(string $openingAmount = '1000000', array $preCutoverReturnQtys = []): array
    {
        $this->stock(['8', '30']);
        $sale = Sale::query()->findOrFail($this->postSale($this->confirmed([
            ...$this->input('10', '40000'), 'sale_kind' => 'WHOLESALE', 'customer_id' => $this->customer->id,
        ]), 'legacy-refund-original-sale')['document_id']);
        $returned = [];
        foreach ($preCutoverReturnQtys as $index => $qty) {
            $returned[] = app(ReceiveSaleReturn::class)->handle($this->actor, $sale->id, 'legacy-refund-old-return-'.$index, $this->receiveReturnInput($sale, $qty));
        }
        $this->closeCount($this->approveCount($this->saveCount($this->beginCount())));
        $close = ShiftCloseSnapshot::query()->where('shift_id', $this->shift)->sole();
        $now = app(Clock::class)->now();
        $this->batch = ReceivableCutoverBatch::query()->create([
            'site_id' => $this->site->id, 'code' => 'LEGACY-REFUND-CUTOVER', 'state' => 'LEGACY_FROZEN', 'version' => 1,
            'proposed_cutoff_at' => $now, 'final_cutoff_at' => $now, 'legacy_shift_id' => $this->shift,
            'legacy_business_period_id' => $close->business_period_id, 'legacy_close_snapshot_id' => $close->id,
            'legacy_basis_fingerprint' => $close->snapshot_fingerprint, 'source_note' => 'Đối chiếu sổ cũ và các đơn trước chuyển sổ.',
            'created_by' => $this->actor->id, 'frozen_by' => $this->actor->id, 'frozen_at' => $now,
        ]);
        SitePaymentSetting::query()->create(['site_id' => $this->site->id, 'enabled' => false,
            'cutover_batch_id' => $this->batch->id, 'version' => 1]);
        $this->opening($openingAmount, 'legacy-refund-opening');
        $this->activateFixture();
        $this->checkoutSession = $this->openCash(key: 'legacy-refund-cash');
        $this->shift = $this->checkoutSession->shift_id;

        return [$sale, $returned];
    }

    private function registerLegacyReturn(string $returnId, string $key): ReturnFinancialResolution
    {
        $facts = app(ReadSnapshot::class)->run(fn () => app(ReturnFinancialState::class)->registration('RETURN', $returnId));
        $result = app(RegisterReturnResolution::class)->handle($this->actor, $key, [
            'schema' => 1, 'source_kind' => 'RETURN', 'source_id' => $returnId,
            'expected_source_version' => $facts->body['source_version'], 'expected_source_fingerprint' => $facts->body['source_fingerprint'],
            'expected_shift_id' => $this->shift, 'reason' => 'Đăng ký xử lý tài chính cho hàng đã nhận từ trước chuyển sổ.',
        ]);

        return ReturnFinancialResolution::query()->whereKey($result['document_id'])->firstOrFail();
    }

    public function test_cn64_return_of_a_legacy_sale_waits_for_typed_opening_and_exact_sale_evidence(): void
    {
        [, $returned] = $this->legacy(preCutoverReturnQtys: ['5']);
        $resolution = $this->registerLegacyReturn($returned[0]['document_id'], 'legacy-cn64-register');
        $this->assertSame(['LEGACY', 'LEGACY_MANUAL_SPLIT', '200000', 'PENDING_REVIEW'], [$resolution->basis_kind, $resolution->settlement_policy, $resolution->return_value, $resolution->status]);
        $input = $this->returnApprovalInput($resolution);
        $before = $this->rowDigests();
        $this->domain('RETURN_OPENING_EVIDENCE_REQUIRED', fn () => app(PreviewReturnResolution::class)->handle($this->actor, $input));
        $this->assertSame($before, $this->rowDigests());
        $input = [...$input, 'opening_receivable_id' => $this->account()->opening_receivable_id,
            'legacy_sale_unpaid_cap' => '150000', 'legacy_evidence_note' => 'Sổ cũ ghi đơn này còn nợ150000, đã gồm trong số đầu của đúng điểm.'];
        $result = $this->approveReturn($input);
        $this->assertSame(['125000', '75000'], [$result['refund_amount'], $result['debt_cancel_amount']]);
        $this->assertSame('925000', $this->account()->balance);
        $entry = ReceivableEntry::query()->where('entry_type', 'RETURN_DEBT_CANCEL')->sole();
        $this->assertSame(['-75000', $resolution->id], [$entry->signed_amount, $entry->return_financial_resolution_id]);
        $this->assertSame($this->account()->opening_receivable_id, $resolution->fresh()->opening_receivable_id);
        $this->assertLedgersReconcile();
    }

    public function test_existing_stock_only_return_is_registered_explicitly_once_without_rewriting_stock_or_source_claim(): void
    {
        [, $returnedList] = $this->legacy(preCutoverReturnQtys: ['5']);
        $returned = $returnedList[0];
        $this->assertArrayNotHasKey('financial_resolution_id', $returned);
        $this->assertSame(0, ReturnFinancialResolution::query()->count());
        $before = $this->rowDigests();
        $facts = app(ReadSnapshot::class)->run(fn () => app(ReturnFinancialState::class)->registration('RETURN', $returned['document_id']));
        $this->assertSame($before, $this->rowDigests());
        $immutable = $this->rowDigests(['sale_returns', 'sale_return_lines', 'stock_events', 'stock_movements', 'stock_balances', 'sales', 'sale_items']);
        $input = ['schema' => 1, 'source_kind' => 'RETURN', 'source_id' => $returned['document_id'],
            'expected_source_version' => $facts->body['source_version'], 'expected_source_fingerprint' => $facts->body['source_fingerprint'],
            'expected_shift_id' => $this->shift, 'reason' => 'Đăng ký xử lý tài chính cho hàng đã nhận từ trước chuyển sổ.'];
        $result = app(RegisterReturnResolution::class)->handle($this->actor, 'legacy-register-return', $input);
        $this->assertSame('PENDING_REVIEW', $result['status']);
        $this->assertSame(1, ReturnFinancialResolution::query()->count());
        $after = $this->rowDigests();
        $this->assertRefundResult($result, app(RegisterReturnResolution::class)->handle($this->actor, 'legacy-register-return', $input));
        $this->assertSame($after, $this->rowDigests());
        $this->domain('RETURN_RESOLUTION_ALREADY_EXISTS', fn () => app(RegisterReturnResolution::class)->handle($this->actor, 'legacy-register-duplicate', $input));
        $this->assertSame($after, $this->rowDigests());
        $this->assertSame($immutable, $this->rowDigests(array_keys($immutable)));
        $this->assertLedgersReconcile();
    }

    public function test_two_legacy_approvals_share_the_real_opening_ceiling_and_preserve_the_first_evidence_prefix(): void
    {
        [, $returned] = $this->legacy(preCutoverReturnQtys: ['5', '2.5']);
        $first = $this->registerLegacyReturn($returned[0]['document_id'], 'legacy-first-register');
        $evidence = ['opening_receivable_id' => $this->account()->opening_receivable_id,
            'legacy_sale_unpaid_cap' => '150000', 'legacy_evidence_note' => 'Đơn này còn nợ150000 trong khoản nợ đầu đã đối chiếu.'];
        $this->approveReturn([...$this->returnApprovalInput($first), ...$evidence]);
        $historical = app(ReadSnapshot::class)->run(fn () => app(ReturnFinancialState::class)->readApprovedCreationOnly($first->id))->body;
        $second = $this->registerLegacyReturn($returned[1]['document_id'], 'legacy-second-register');
        $result = $this->approveReturn([...$this->returnApprovalInput($second, '60000', '40000', '125000', '75000'), ...$evidence], 'legacy-second-approval');
        $this->assertSame(['60000', '40000'], [$result['refund_amount'], $result['debt_cancel_amount']]);
        $this->assertSame('885000', $this->account()->balance);
        $this->assertSame('75000', $second->fresh()->legacy_prior_opening_debt_cancel);
        $this->assertSame('75000', $second->fresh()->legacy_prior_sale_debt_cancel);
        $this->assertRefundResult($historical, app(ReadSnapshot::class)->run(fn () => app(ReturnFinancialState::class)->readApprovedCreationOnly($first->id))->body);
        $this->assertLedgersReconcile();
    }
}
