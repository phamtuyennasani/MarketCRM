<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Services;

use App\Modules\Payments\Refunds\Data\RefundCommandResult;
use App\Modules\Payments\Refunds\Data\RefundLockIds;
use App\Modules\Payments\Refunds\Data\ReturnApprovalData;
use App\Modules\Payments\Refunds\Data\ReturnResolutionSnapshot;
use App\Modules\Payments\Refunds\Math\CalculateReturnResolution;
use App\Modules\Payments\Refunds\Math\RefundError;
use App\Modules\Payments\Refunds\Math\ReturnResolutionData;
use App\Modules\Payments\Refunds\Queries\RefundRows;
use App\Modules\Payments\Refunds\Sources\RefundClaimProof;
use App\Modules\Payments\Refunds\Sources\ReturnStockSourceProof;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use Brick\Math\BigInteger;
use Carbon\CarbonImmutable;

/** Typed legacy basis and verified prior cancellation legs; no implicit allocation from account balance. */
final class LegacyReturnOpening
{
    public function __construct(private RefundRows $rows, private RefundClaimProof $claims, private ReturnStockSourceProof $stock,
        private CalculateReturnResolution $calculator, private CanonicalPayload $payloads, private ReturnApprovalEvidence $receipts) {}

    /** @param array<string,mixed>|null $account
     * @return array<string,mixed>
     */
    public function payment(ReturnResolutionSnapshot $snapshot, ReturnApprovalData $approval, ?array $account, string $connection, bool $lock): array
    {
        $input = $approval->values;
        if (! $this->needsOpening($snapshot, $approval)) {
            Guard::check($input['opening_receivable_id'] === null && $input['legacy_sale_unpaid_cap'] === null, 'RETURN_UNUSED_OPENING_EVIDENCE');
            $note = $input['legacy_evidence_note'] ?? $input['evidence_note'];

            return ['mode' => 'LEGACY_PAID_EVIDENCE', 'evidence_note' => $note];
        }
        $proof = $this->evidence($snapshot, $approval, $account, $connection, $lock);
        Guard::check($proof !== null, 'RETURN_OPENING_EVIDENCE_REQUIRED');
        $sum = BigInteger::zero();
        foreach ($proof['prior_cancellations'] as $row) {
            $sum = $sum->plus($row['debt_cancel_amount']);
        }

        return ['mode' => 'LEGACY_OPENING', 'opening' => ['id' => $proof['opening']['id'], 'site_id' => $proof['opening']['site_id'],
            'customer_id' => $proof['opening']['customer_id'], 'amount' => $proof['opening']['opening_amount'], 'status' => 'POSTED'],
            'sale_id' => $snapshot->body['sale']['id'], 'evidenced_original_unpaid' => $input['legacy_sale_unpaid_cap'],
            'prior_opening_cancellations' => (string) $sum, 'evidence_note' => $input['legacy_evidence_note']];
    }

    /** @param array<string,mixed>|null $account
     * @return array<string,mixed>|null
     */
    public function evidence(ReturnResolutionSnapshot $snapshot, ReturnApprovalData $approval, ?array $account, string $connection, bool $lock, ?string $priorThroughSequence = null): ?array
    {
        if ($snapshot->body['payment_basis']['mode'] !== 'LEGACY' || ! $this->needsOpening($snapshot, $approval)) {
            return null;
        }
        $input = $approval->values;
        if ($input['opening_receivable_id'] === null || $input['legacy_sale_unpaid_cap'] === null || $input['legacy_evidence_note'] === null) {
            throw new DomainError('RETURN_OPENING_EVIDENCE_REQUIRED', 'Giảm nợ từ đơn cũ cần chứng từ nợ đầu và căn cứ giới hạn riêng của đơn.', 422);
        }
        Guard::check($account !== null, 'RETURN_OPENING_ACCOUNT_REQUIRED');
        $sale = $snapshot->body['sale'];
        $opening = $this->rows->row('opening_receivables', $input['opening_receivable_id'], $connection, $lock);
        Guard::check($opening['status'] === 'POSTED' && $opening['site_id'] === $sale['site_id'] && $opening['customer_id'] === $sale['customer_id']
            && $opening['account_id'] === $account['id'] && $account['initialization_status'] === 'READY'
            && $account['initialization_origin'] === 'LEGACY_OPENING' && $account['opening_receivable_id'] === $opening['id']
            && $account['cutover_batch_id'] === $opening['cutover_batch_id'] && $account['initialized_by'] === $opening['posted_by'], 'RETURN_OPENING_SCOPE_MISMATCH');
        $batch = $this->rows->row('receivable_cutover_batches', $opening['cutover_batch_id'], $connection, $lock);
        Guard::check($batch['site_id'] === $sale['site_id'] && $batch['final_cutoff_at'] === $opening['cutoff_at']
            && $batch['legacy_basis_fingerprint'] === $opening['legacy_basis_fingerprint'], 'RETURN_OPENING_BASIS');
        $close = $this->rows->row('shift_close_snapshots', $batch['legacy_close_snapshot_id'], $connection, $lock);
        $shift = $this->rows->row('shifts', $batch['legacy_shift_id'], $connection, $lock);
        Guard::check($close['site_id'] === $sale['site_id'] && $close['shift_id'] === $batch['legacy_shift_id']
            && $close['business_period_id'] === $batch['legacy_business_period_id'] && $close['snapshot_fingerprint'] === $opening['legacy_basis_fingerprint']
            && $close['closed_at'] <= $opening['cutoff_at'] && $shift['site_id'] === $sale['site_id']
            && $shift['business_period_id'] === $batch['legacy_business_period_id'] && $shift['operating_mode'] === 'STOCK_ONLY'
            && $shift['status'] === 'CLOSED' && $shift['closed_at'] <= $opening['cutoff_at'], 'RETURN_OPENING_BASIS');
        $entries = $this->rows->query($this->rows->connection($connection)->table('receivable_entries')
            ->where(fn ($q) => $q->where('opening_receivable_id', $opening['id'])
                ->orWhere(fn ($q) => $q->where('source_type', 'OPENING_RECEIVABLE')->where('source_id', $opening['id']))), $lock);
        Guard::check(count($entries) === 1, 'RETURN_OPENING_ENTRY');
        $entry = $entries[0];
        Guard::check($entry['account_id'] === $account['id'] && $entry['customer_id'] === $sale['customer_id'] && $entry['site_id'] === $sale['site_id']
            && $entry['entry_type'] === 'OPENING' && $entry['source_type'] === 'OPENING_RECEIVABLE' && $entry['source_leg'] === 'OPENING'
            && $entry['source_id'] === $opening['id'] && $entry['opening_receivable_id'] === $opening['id']
            && $entry['signed_amount'] === $opening['opening_amount'] && $entry['balance_before'] === '0'
            && $entry['balance_after'] === $opening['opening_amount'] && $entry['sequence'] === '1' && $entry['actor_id'] === $opening['posted_by']
            && $entry['shift_id'] === null && $entry['business_period_id'] === null
            && $entry['payment_receipt_id'] === null && $entry['sale_settlement_snapshot_id'] === null
            && $entry['receivable_adjustment_id'] === null && $entry['settlement_correction_id'] === null
            && $entry['return_financial_resolution_id'] === null, 'RETURN_OPENING_ENTRY');
        $request = $this->rows->row('request_results', $opening['request_result_id'], $connection, $lock);
        $expected = ['type' => 'OPENING_RECEIVABLE', 'document_id' => $opening['id'], 'opening_receivable_id' => $opening['id'],
            'account_id' => $account['id'], 'customer_id' => $sale['customer_id'], 'site_id' => $sale['site_id'], 'entry_id' => $entry['id'],
            'version' => 2, 'balance' => $opening['opening_amount'], 'last_sequence' => '1', 'initialization_status' => 'READY',
            'posted_at' => CarbonImmutable::parse($opening['posted_at'], 'UTC')->format('Y-m-d\TH:i:s.u\Z')];
        Guard::check($request['operation'] === 'receivables.opening.post' && $request['actor_user_id'] === $opening['posted_by']
            && $request['site_id'] === $sale['site_id'] && $request['posted_at'] !== null && $request['result_reference'] === $opening['id']
            && is_array($request['result_payload']) && Guard::same($request['result_payload'], $expected), 'RETURN_OPENING_COMMAND');
        $prior = $this->prior($snapshot, $opening, $connection, $lock, $priorThroughSequence);
        $basis = array_intersect_key($batch, array_flip(['id', 'site_id', 'final_cutoff_at', 'legacy_shift_id', 'legacy_business_period_id',
            'legacy_close_snapshot_id', 'legacy_basis_fingerprint']));

        return ['opening' => $opening, 'entry' => $entry, 'request' => $request, 'basis' => $basis,
            'sale_id' => $sale['id'], 'prior_cancellations' => $prior];
    }

    /** Verify the original opening evidence prefix, without importing later approvals into its history.
     * @param  array<string,mixed>|null  $account
     * @param  array<string,mixed>|null  $captured
     * @return array<string,mixed>|null
     */
    public function captured(ReturnResolutionSnapshot $snapshot, ReturnApprovalData $approval, ?array $account, ?array $captured,
        string $connection = 'mysql_report', bool $lock = false): ?array
    {
        if ($captured === null) {
            Guard::check($snapshot->body['payment_basis']['mode'] !== 'LEGACY' || ! $this->needsOpening($snapshot, $approval), 'RETURN_OPENING_EVIDENCE_HISTORY');

            return null;
        }
        Guard::check(is_array($captured['opening'] ?? null) && Guard::uuid($captured['opening']['account_id'] ?? null)
            && is_array($snapshot->body['account'] ?? null), 'RETURN_OPENING_EVIDENCE_HISTORY');
        $recordedAccount = $snapshot->body['account'];
        $through = $recordedAccount['last_sequence'];
        Guard::sequence($through);
        $currentAccount = $this->rows->row('customer_site_accounts', $captured['opening']['account_id'], $connection, $lock);
        Guard::check($recordedAccount['id'] === $currentAccount['id'] && $account !== null && $account['id'] === $currentAccount['id']
            && Guard::sequence($through)->isLessThanOrEqualTo(Guard::sequence($currentAccount['last_sequence'])), 'RETURN_OPENING_EVIDENCE_HISTORY');
        $verified = $this->evidence($snapshot, $approval, $currentAccount, $connection, $lock, $through);
        Guard::check($verified !== null && Guard::same($verified, $captured), 'RETURN_OPENING_EVIDENCE_HISTORY');

        return $verified;
    }

    /** @param array<string,mixed>|null $account
     * @return array<string,mixed>
     */
    public function discovery(ReturnResolutionSnapshot $snapshot, ReturnApprovalData $approval, ?array $account, string $connection): array
    {
        $proof = $this->evidence($snapshot, $approval, $account, $connection, false);
        $set = ['site_id' => $snapshot->body['resolution']['site_id']];
        $sets = [];
        if ($proof !== null) {
            $set['account_ids'] = [$proof['opening']['account_id']];
            $set['customer_ids'] = [$proof['opening']['customer_id']];
            $set['resolution_ids'] = array_column($proof['prior_cancellations'], 'id');
            $set['sale_ids'] = array_column($proof['prior_cancellations'], 'sale_id');
            foreach ($proof['prior_cancellations'] as $prior) {
                $row = $this->rows->row('return_financial_resolutions', $prior['id'], $connection);
                $sets[] = $this->receipts->discovery(new ReturnResolutionSnapshot($row['approval_manifest']['source'], ['site_id' => $set['site_id']]),
                    ReturnApprovalData::from($row['normalized_approval']), $connection);
            }
        }

        return RefundLockIds::merge($set, ...$sets);
    }

    private function needsOpening(ReturnResolutionSnapshot $snapshot, ReturnApprovalData $approval): bool
    {
        return $approval->values['debt_cancel_amount'] !== '0' || $snapshot->body['sale']['prior_debt_cancel_amount'] !== '0';
    }

    /** @param array<string,mixed> $opening
     * @return list<array<string,mixed>>
     */
    private function prior(ReturnResolutionSnapshot $snapshot, array $opening, string $connection, bool $lock, ?string $throughSequence = null): array
    {
        $rows = $this->rows->read('return_financial_resolutions', $connection, ['opening_receivable_id' => $opening['id']], lock: $lock);
        usort($rows, static fn (array $left, array $right): int => Guard::sequence($left['account_sequence_after'] ?? null)
            ->compareTo(Guard::sequence($right['account_sequence_after'] ?? null)));
        $result = [];
        $total = BigInteger::zero();
        foreach ($rows as $row) {
            if ($row['id'] === $snapshot->body['resolution']['id']) {
                continue;
            }
            if ($throughSequence !== null && Guard::sequence($row['account_sequence_after'])->isGreaterThan(Guard::sequence($throughSequence))) {
                continue;
            }
            Guard::check(in_array($row['status'], ['APPROVED_PENDING_PAYOUT', 'SETTLED'], true) && $row['version'] === 2
                && $row['site_id'] === $opening['site_id'] && $row['customer_id'] === $opening['customer_id']
                && $row['account_id'] === $opening['account_id'] && Guard::money($row['debt_cancel_amount'])->isPositive(), 'RETURN_OPENING_PRIOR_PROOF');
            $source = $this->stock->read($row['source_kind'], $row['source_id'], $connection, $lock);
            Guard::check($source->body['sale_id'] === $row['sale_id'] && $source->body['return_value'] === $row['return_value'], 'RETURN_OPENING_PRIOR_PROOF');
            Guard::check(is_array($row['normalized_approval']), 'RETURN_OPENING_PRIOR_PROOF');
            $normalized = ReturnApprovalData::from($row['normalized_approval']);
            $request = $this->rows->row('request_results', $row['approve_request_result_id'], $connection, $lock);
            $this->claims->claim($row, [$request['id'] => $request], 'approve_request_result_id', RefundCommandResult::APPROVE,
                $row['approved_by'], $row['id'], RefundCommandResult::fromSourceFacts($row, RefundCommandResult::APPROVE),
                $this->payloads->hash(['site_id' => $row['site_id'], 'payload' => $normalized->payload()]));
            $manifest = $row['approval_manifest'];
            Guard::check(is_array($manifest) && is_array($manifest['facts'] ?? null) && is_array($manifest['plan'] ?? null), 'RETURN_OPENING_PRIOR_PROOF');
            try {
                $facts = ReturnResolutionData::from($manifest['facts']);
                $plan = $this->calculator->calculate($facts);
            } catch (RefundError) {
                throw new DomainError('RETURN_OPENING_PRIOR_PROOF', 'Căn cứ giảm nợ đầu đã ghi không khớp phép tính được xác minh.');
            }
            Guard::check(Guard::same($plan, $manifest['plan']) && $facts->facts['source']['id'] === $row['id']
                && $facts->facts['source']['site_id'] === $row['site_id'] && $facts->facts['source']['sale_id'] === $row['sale_id']
                && $facts->facts['source']['kind'] === $row['source_kind'] && $facts->facts['source']['value'] === $row['return_value']
                && $facts->facts['payment']['mode'] === 'LEGACY_OPENING' && $facts->facts['payment']['opening']['id'] === $opening['id']
                && $facts->facts['payment']['opening']['amount'] === $opening['opening_amount']
                && $facts->facts['payment']['prior_opening_cancellations'] === (string) $total
                && $row['legacy_prior_opening_debt_cancel'] === (string) $total
                && $plan['debt_cancel_amount'] === $row['debt_cancel_amount'] && $plan['refund_amount'] === $row['refund_amount'], 'RETURN_OPENING_PRIOR_PROOF');
            $confirmed = $facts->facts['confirmation'];
            Guard::check(Guard::same($confirmed, ['paid_total' => $normalized->values['confirmed_remaining_paid_amount'],
                'unpaid_total' => $normalized->values['confirmed_remaining_unpaid_amount'], 'confirmed_paid_amount' => $normalized->values['confirmed_paid_amount'],
                'confirmed_unpaid_amount' => $normalized->values['confirmed_unpaid_amount'], 'refund_amount' => $normalized->values['refund_amount'],
                'debt_cancel_amount' => $normalized->values['debt_cancel_amount'], 'reason' => $normalized->values['reason'],
                'evidence_note' => $normalized->values['evidence_note']]) && $normalized->values['resolution_id'] === $row['id']
                && $normalized->values['opening_receivable_id'] === $opening['id']
                && $normalized->values['legacy_sale_unpaid_cap'] === $facts->facts['payment']['evidenced_original_unpaid']
                && $normalized->values['legacy_evidence_note'] === $facts->facts['payment']['evidence_note'], 'RETURN_OPENING_PRIOR_PROOF');
            Guard::check(is_array($manifest['source'] ?? null) && is_array($manifest['evidence']['receipts'] ?? null), 'RETURN_OPENING_PRIOR_PROOF');
            $this->receipts->captured(new ReturnResolutionSnapshot($manifest['source'], ['site_id' => $row['site_id']]),
                $normalized, $manifest['evidence']['receipts'], $connection, $lock);
            $entry = $this->rows->row('receivable_entries', $row['debt_entry_id'], $connection, $lock);
            Guard::check($entry['return_financial_resolution_id'] === $row['id'] && $entry['source_type'] === 'RETURN_FINANCIAL_RESOLUTION'
                && $entry['source_id'] === $row['id'] && $entry['source_leg'] === 'RETURN_DEBT_CANCEL' && $entry['entry_type'] === 'RETURN_DEBT_CANCEL'
                && $entry['account_id'] === $opening['account_id'] && $entry['site_id'] === $opening['site_id'] && $entry['customer_id'] === $opening['customer_id']
                && $entry['signed_amount'] === '-'.$row['debt_cancel_amount'] && $entry['actor_id'] === $row['approved_by']
                && $entry['balance_before'] === $row['account_balance_before'] && $entry['balance_after'] === $row['account_balance_after']
                && $entry['sequence'] === $row['account_sequence_after'] && $entry['shift_id'] === $row['posting_shift_id']
                && $entry['business_period_id'] === $row['posting_period_id'] && $entry['opening_receivable_id'] === null
                && $entry['payment_receipt_id'] === null && $entry['sale_settlement_snapshot_id'] === null && $entry['settlement_correction_id'] === null,
                'RETURN_OPENING_PRIOR_PROOF');
            $total = $total->plus($row['debt_cancel_amount']);
            Guard::check($total->isLessThanOrEqualTo($opening['opening_amount']), 'RETURN_OPENING_LIMIT_EXCEEDED');
            $result[] = ['id' => $row['id'], 'sale_id' => $row['sale_id'], 'debt_cancel_amount' => $row['debt_cancel_amount'],
                'approval_fingerprint' => $this->payloads->hash($manifest), 'request_result_id' => $request['id'], 'debt_entry_id' => $entry['id']];
        }

        return $result;
    }
}
