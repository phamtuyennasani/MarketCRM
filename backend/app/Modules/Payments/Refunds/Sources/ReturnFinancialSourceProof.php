<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Sources;

use App\Modules\Payments\Refunds\Data\CurrentRefundClaim;
use App\Modules\Payments\Refunds\Data\RefundCommandResult as Results;
use App\Modules\Payments\Refunds\Data\RefundLockIds;
use App\Modules\Payments\Refunds\Data\ReturnApprovalData;
use App\Modules\Payments\Refunds\Data\ReturnRegistrationData;
use App\Modules\Payments\Refunds\Data\ReturnRegistrationFacts;
use App\Modules\Payments\Refunds\Data\ReturnResolutionSnapshot;
use App\Modules\Payments\Refunds\Queries\RefundRows;
use App\Modules\Payments\Refunds\Services\LegacyReturnOpening;
use App\Modules\Payments\Refunds\Services\RefundCalculations;
use App\Modules\Payments\Refunds\Services\ReturnApprovalEvidence;
use App\Modules\Payments\Refunds\Services\ReturnPaymentBasis;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Modules\Sales\Actions\ReceiveSaleReturn;
use App\Modules\Sales\Actions\VoidSale;
use App\Support\Commands\CanonicalPayload;
use App\Support\Commands\CommandContext;
use Brick\Math\BigInteger;

/** Immutable registration/approval proof. Never composes live obligation progression. */
final class ReturnFinancialSourceProof
{
    public function __construct(private RefundRows $rows, private ReturnStockSourceProof $stock,
        private ReturnPaymentBasis $payments, private RefundClaimProof $claims, private RefundCalculations $math,
        private ReturnApprovalEvidence $evidence, private LegacyReturnOpening $legacy,
        private ObligationCreationFacts $creations, private CanonicalPayload $payloads) {}

    public function read(string $id, string $connection = 'mysql_report', bool $lock = false,
        ?CurrentRefundClaim $current = null): ReturnResolutionSnapshot
    {
        return $this->verify($id, $connection, $lock, $current);
    }

    /** Exact staged negative leg; the caller alone writes ledger/account/backlink in its owning transaction.
     * @return array<string,mixed>
     */
    public function postingEntry(string $id, CommandContext $context, string $connection = 'mysql'): array
    {
        $current = $this->rows->currentClaim($context, $connection);
        $raw = $this->rows->row('return_financial_resolutions', $id, $connection, true);
        $policy = $raw['settlement_policy'] ?? 'LEGACY_MANUAL_SPLIT';
        $expectedOperation = $policy === 'DEBT_FIRST' ? ReceiveSaleReturn::OPERATION : Results::APPROVE;
        Guard::check($context->operation === $expectedOperation, 'RETURN_STAGED_ENTRY');
        $state = $this->verify($id, $connection, true, $current, true);
        $header = $state->body['resolution'];
        Guard::check(Guard::money($header['debt_cancel_amount'])->isPositive() && $header['debt_entry_id'] === null,
            'RETURN_STAGED_ENTRY');
        $account = $this->rows->row('customer_site_accounts', $header['account_id'], $connection, true);
        Guard::check($account['initialization_status'] === 'READY' && $account['balance'] === $header['account_balance_before']
            && $account['version'] === $header['account_version_before'] && $account['last_sequence'] === $header['account_sequence_before'],
            'RETURN_STAGED_ENTRY');

        return ['account_id' => $header['account_id'], 'customer_id' => $header['customer_id'], 'site_id' => $header['site_id'],
            'signed_amount' => $header['debt_signed_amount'], 'balance_before' => $header['account_balance_before'],
            'balance_after' => $header['account_balance_after'], 'version_before' => $header['account_version_before'],
            'version_after' => $header['account_version_after'], 'sequence_before' => $header['account_sequence_before'],
            'sequence_after' => $header['account_sequence_after'], 'shift_id' => $header['posting_shift_id'],
            'business_period_id' => $header['posting_period_id'], 'actor_id' => $header['approved_by']];
    }

    /** Canonical pre-settlement snapshot for atomic DEBT_FIRST counter returns.
     * @return array{schema:int,source:array<string,mixed>,sale:array<string,mixed>,payment_basis:array<string,mixed>,prior_resolutions:list<array<string,mixed>>,account:array<string,mixed>|null}
     */
    public function debtFirstBeforeSnapshot(ReturnRegistrationFacts $registration, CommandContext $command, string $connection = 'mysql'): array
    {
        $body = $registration->body;
        $current = $this->rows->currentClaim($command, $connection);
        $headers = $this->rows->read('return_financial_resolutions', $connection, ['sale_id' => $body['sale_id']], lock: true);
        $final = [];
        foreach ($headers as $header) {
            Guard::check(in_array($header['status'], ['PENDING_REVIEW', 'APPROVED_PENDING_PAYOUT', 'SETTLED'], true), 'RETURN_APPROVAL_PHASE');
            if (in_array($header['status'], ['APPROVED_PENDING_PAYOUT', 'SETTLED'], true)) {
                $final[$header['id']] = $header;
            }
        }
        $prior = [];
        while ($final !== []) {
            $matches = [];
            foreach ($final as $key => $header) {
                $captured = $header['approval_manifest']['source']['prior_resolutions'] ?? null;
                if (is_array($captured) && Guard::same($captured, $prior)) {
                    $matches[] = $key;
                }
            }
            Guard::check(count($matches) === 1, 'RETURN_APPROVAL_HISTORY');
            $key = $matches[0];
            $header = $final[$key];
            unset($final[$key]);
            $prior[] = $this->descriptor($header);
            usort($prior, static fn (array $left, array $right): int => strcmp($left['id'], $right['id']));
        }
        $basis = $this->payments->read($body['sale_id'], $connection, true);
        $sale = $this->sale($registration, $prior, $connection, true, $current);

        return ['schema' => 2, 'source' => $body, 'sale' => $sale, 'payment_basis' => $basis['payment_basis'],
            'prior_resolutions' => $prior, 'account' => $basis['account']];
    }

    private function verify(string $id, string $connection, bool $lock, ?CurrentRefundClaim $current,
        bool $stagedEntry = false): ReturnResolutionSnapshot
    {
        $target = $this->rows->row('return_financial_resolutions', $id, $connection, $lock);
        $headers = $this->rows->read('return_financial_resolutions', $connection, ['sale_id' => $target['sale_id']], lock: $lock);
        $final = [];
        foreach ($headers as $header) {
            Guard::check(in_array($header['status'], ['PENDING_REVIEW', 'POSTING', 'APPROVED_PENDING_PAYOUT', 'SETTLED'], true), 'RETURN_APPROVAL_PHASE');
            if ($header['status'] === 'POSTING') {
                Guard::check($stagedEntry && $header['id'] === $id && $current !== null, 'RETURN_APPROVAL_PHASE');
            }
            if (in_array($header['status'], ['APPROVED_PENDING_PAYOUT', 'SETTLED'], true)) {
                $final[$header['id']] = $header;
            }
        }
        $prior = [];
        $states = [];
        $ids = RefundLockIds::normalize(['site_id' => $target['site_id'], 'sale_ids' => [$target['sale_id']], 'resolution_ids' => array_column($headers, 'id')]);
        // A Site-serialized approval captures every earlier decision. Its exact
        // prior set forms a unique chain, even when timestamps tie or IDs do not.
        while ($final !== []) {
            $matches = [];
            foreach ($final as $key => $header) {
                $captured = $header['approval_manifest']['source']['prior_resolutions'] ?? null;
                if (is_array($captured) && Guard::same($captured, $prior)) {
                    $matches[] = $key;
                }
            }
            Guard::check(count($matches) === 1, 'RETURN_APPROVAL_HISTORY');
            $key = $matches[0];
            $header = $final[$key];
            unset($final[$key]);
            $state = ($header['settlement_policy'] ?? 'LEGACY_MANUAL_SPLIT') === 'DEBT_FIRST'
                ? $this->approvedDebtFirst($header, $prior, $connection, $lock, $current !== null && $key === $id ? $current : null)
                : $this->approved($header, $prior, $connection, $lock, $current !== null && $key === $id ? $current : null);
            $states[$key] = $state;
            $ids = RefundLockIds::merge($ids, $state->lockIds);
            $prior[] = $this->descriptor($header);
            usort($prior, static fn (array $left, array $right): int => strcmp($left['id'], $right['id']));
        }
        if (isset($states[$id])) {
            return new ReturnResolutionSnapshot($states[$id]->body, $ids);
        }
        if ($stagedEntry) {
            $state = ($target['settlement_policy'] ?? 'LEGACY_MANUAL_SPLIT') === 'DEBT_FIRST'
                ? $this->approvedDebtFirst($target, $prior, $connection, true, $current, true)
                : $this->approved($target, $prior, $connection, true, $current, true);
        } else {
            Guard::check($target['status'] === 'PENDING_REVIEW' && $target['version'] === 1, 'RETURN_APPROVAL_PHASE');
            $registration = $this->registration($target, $connection, $lock, $current);
            $basis = $this->payments->read($target['sale_id'], $connection, $lock);
            $sale = $this->sale($registration, $prior, $connection, $lock, $current);
            $this->pending($target);
            $state = new ReturnResolutionSnapshot(['schema' => 1, 'resolution' => $target, 'source' => $registration->body,
                'sale' => $sale, 'payment_basis' => $basis['payment_basis'], 'prior_resolutions' => $prior,
                'account' => $basis['account'], 'obligation' => null], RefundLockIds::merge($registration->lockIds, $basis['lock_ids']));
        }

        return new ReturnResolutionSnapshot($state->body, RefundLockIds::merge($ids, $state->lockIds));
    }

    /** @param array<string,mixed> $header */
    private function registration(array $header, string $connection, bool $lock, ?CurrentRefundClaim $current): ReturnRegistrationFacts
    {
        $stock = $this->stock->read($header['source_kind'], $header['source_id'], $connection, $lock, $current);
        $registration = $this->payments->registration($stock, $connection, $lock);
        $manifest = $header['source_manifest'];
        Guard::check(is_array($manifest) && is_array($manifest['registration_command'] ?? null), 'RETURN_REGISTRATION_PROOF');
        $command = $manifest['registration_command'];
        unset($manifest['registration_command']);
        Guard::check(Guard::same($manifest, $registration->body), 'RETURN_REGISTRATION_PROOF');
        $body = $registration->body;
        foreach (['sale_id', 'site_id', 'source_kind', 'source_id', 'customer_id', 'source_shift_id', 'source_period_id', 'source_version',
            'source_fingerprint', 'return_value'] as $field) {
            Guard::check($header[$field] === $body[$field], 'RETURN_REGISTRATION_PROOF');
        }
        $basis = $body['payment_basis'];
        Guard::check($header['basis_kind'] === ($basis['basis_kind'] === 'KNOWN_PAYMENT' ? 'CHECKOUT' : 'LEGACY')
            && $header['sale_settlement_snapshot_id'] === $basis['sale_settlement_snapshot_id']
            && $header['payment_receipt_id'] === $basis['payment_receipt_id']
            && ($header['source_kind'] === 'RETURN'
                ? $header['sale_return_id'] === $header['source_id'] && $header['sale_correction_id'] === null && $header['correction_type'] === null
                : $header['sale_correction_id'] === $header['source_id'] && $header['sale_return_id'] === null && $header['correction_type'] === 'VOID'), 'RETURN_REGISTRATION_PROOF');
        Guard::check(count($command) === 4 && array_diff(array_keys($command), ['mode', 'operation', 'normalized_payload', 'payload_hash']) === [], 'RETURN_REGISTRATION_PROOF');
        $claim = $this->rows->row('request_results', $header['create_request_result_id'], $connection, $lock);
        if ($command['mode'] === 'MANUAL') {
            Guard::check(is_array($command['normalized_payload']) && $command['operation'] === Results::REGISTER, 'RETURN_REGISTRATION_PROOF');
            $input = ReturnRegistrationData::from($command['normalized_payload'])->payload();
            Guard::check(Guard::same($input, $command['normalized_payload']) && $input['source_kind'] === $header['source_kind']
                && $input['source_id'] === $header['source_id'] && $input['expected_source_version'] === $header['source_version']
                && $input['expected_source_fingerprint'] === $header['source_fingerprint'] && $input['reason'] === $header['reason']
                && $command['payload_hash'] === $this->payloads->hash(['site_id' => $header['site_id'], 'payload' => $input]), 'RETURN_REGISTRATION_PROOF');
            $this->claims->claim($header, [$claim['id'] => $claim], 'create_request_result_id', Results::REGISTER,
                $header['created_by'], $header['id'], Results::fromSourceFacts($header, Results::REGISTER), $command['payload_hash'], $current);
        } else {
            $operation = $header['source_kind'] === 'RETURN' ? ReceiveSaleReturn::OPERATION : VoidSale::OPERATION;
            Guard::check($command['mode'] === 'AUTO' && $command['operation'] === $operation && $command['normalized_payload'] === null
                && $header['created_by'] === $body['source_posted_by']
                && $header['create_request_result_id'] === $body['source_request_result_id'] && $command['payload_hash'] === $claim['payload_hash'],
                'RETURN_REGISTRATION_PROOF');
            // The stock proof checks this original outer claim, complete result
            // and optional resolution backlink without recursing into money.
        }

        return $registration;
    }

    /** @param array<string,mixed> $header
     * @param  list<array<string,mixed>>  $prior
     */
    private function approvedDebtFirst(array $header, array $prior, string $connection, bool $lock, ?CurrentRefundClaim $current,
        bool $staged = false): ReturnResolutionSnapshot
    {
        $registration = $this->registration($header, $connection, $lock, $current);
        Guard::check($header['source_kind'] === 'RETURN'
            && ($header['settlement_policy'] ?? null) === 'DEBT_FIRST'
            && $header['approved_by'] === $header['created_by']
            && $header['approve_request_result_id'] === $header['create_request_result_id']
            && $header['posting_shift_id'] === $header['source_shift_id']
            && $header['posting_period_id'] === $header['source_period_id'], 'RETURN_APPROVAL_PROOF');
        $manifest = $header['approval_manifest'];
        Guard::check(is_array($manifest) && ($manifest['schema'] ?? null) === 2 && ($manifest['policy'] ?? null) === 'DEBT_FIRST'
            && is_array($manifest['source'] ?? null) && is_array($manifest['plan'] ?? null) && is_array($manifest['context'] ?? null)
            && $header['normalized_approval'] === null && $header['evidence_refs'] === null && $header['evidence_note'] === null, 'RETURN_APPROVAL_PROOF');
        $before = $manifest['source'];
        Guard::check(($before['schema'] ?? null) === 2 && is_array($before['sale'] ?? null)
            && is_array($before['payment_basis'] ?? null) && array_key_exists('account', $before)
            && ($before['account'] === null || is_array($before['account']))
            && Guard::same($before['source'] ?? [], $registration->body)
            && Guard::same($before['prior_resolutions'] ?? [], $prior), 'RETURN_APPROVAL_PROOF');
        $basis = $this->payments->read($header['sale_id'], $connection, $lock, $header['effective_source_version']);
        Guard::check(Guard::same($before['payment_basis'], $basis['payment_basis']), 'RETURN_PAYMENT_HISTORY');
        $sale = $this->sale($registration, $prior, $connection, $lock, $current, $before['sale']);
        Guard::check(Guard::same($sale, $before['sale']), 'RETURN_APPROVAL_SALE');
        $account = $before['account'];
        if ($header['customer_id'] === null) {
            Guard::check($account === null && $header['account_id'] === null, 'RETURN_ACCOUNT_HISTORY');
        } else {
            Guard::check($account !== null, 'RETURN_ACCOUNT_HISTORY');
            $this->account($account, $header, $connection, $lock);
        }
        $r = Guard::money($header['return_value']);
        $d = $account === null ? BigInteger::zero() : Guard::money($account['balance']);
        $c = $r->isLessThanOrEqualTo($d) ? $r : $d;
        $f = $r->minus($c);
        $dAfter = $d->minus($c);
        $hasDebt = $c->isPositive();
        $hasRefund = $f->isPositive();
        $expectedStatus = $hasRefund ? 'APPROVED_PENDING_PAYOUT' : 'SETTLED';
        $expectedVersionAfter = $account === null ? null : ($hasDebt ? $account['version'] + 1 : $account['version']);
        $expectedSequenceAfter = $account === null ? null : ($hasDebt ? BigInteger::of($account['last_sequence'])->plus(1)->__toString() : (string) $account['last_sequence']);
        $expectedPlan = [
            'return_value' => (string) $r,
            'debt_before' => (string) $d,
            'debt_cancel_amount' => (string) $c,
            'refund_amount' => (string) $f,
            'debt_after' => (string) $dAfter,
            'create_debt_entry' => $hasDebt,
            'create_obligation' => $hasRefund,
            'status' => $expectedStatus,
            'account_delta' => $hasDebt ? (string) $c->negated() : null,
            'account_version_after' => $expectedVersionAfter,
            'account_sequence_after' => $expectedSequenceAfter,
        ];
        Guard::check(Guard::same($expectedPlan, $manifest['plan']), 'RETURN_APPROVAL_PLAN');
        Guard::check($header['status'] === ($staged ? 'POSTING' : $expectedStatus)
            && $header['version'] === ($staged ? 1 : 2)
            && $header['refund_amount'] === (string) $f
            && $header['debt_cancel_amount'] === (string) $c
            && $header['effective_sale_total'] === $sale['value']
            && $header['prior_refund_amount'] === $sale['prior_refund_amount']
            && $header['prior_debt_cancel_amount'] === $sale['prior_debt_cancel_amount']
            && $header['effective_source_version'] === $before['payment_basis']['effective_source_version'], 'RETURN_APPROVAL_FIELDS');
        $known = $before['payment_basis']['mode'] === 'KNOWN_PAYMENT';
        Guard::check($header['effective_paid_amount'] === ($known ? $before['payment_basis']['effective_paid_amount'] : null)
            && $header['effective_credit_amount'] === ($known ? $before['payment_basis']['effective_credit_amount'] : null), 'RETURN_APPROVAL_FIELDS');
        if ($account === null) {
            foreach (['account_id', 'account_balance_before', 'account_balance_after', 'account_version_before', 'account_version_after', 'account_sequence_before', 'account_sequence_after', 'debt_signed_amount'] as $field) {
                Guard::check($header[$field] === null, 'RETURN_APPROVAL_FIELDS');
            }
        } else {
            Guard::check($header['account_id'] === $account['id']
                && $header['account_balance_before'] === (string) $d
                && $header['account_balance_after'] === (string) $dAfter
                && $header['account_version_before'] === $account['version']
                && $header['account_version_after'] === $expectedVersionAfter
                && $header['account_sequence_before'] === (string) $account['last_sequence']
                && $header['account_sequence_after'] === $expectedSequenceAfter
                && $header['debt_signed_amount'] === ($hasDebt ? (string) $c->negated() : null), 'RETURN_APPROVAL_FIELDS');
        }
        foreach (['opening_receivable_id', 'legacy_opening_amount', 'legacy_sale_unpaid_cap', 'legacy_prior_sale_debt_cancel', 'legacy_prior_opening_debt_cancel', 'legacy_evidence_note',
            'confirmed_remaining_paid_amount', 'confirmed_remaining_unpaid_amount', 'confirmed_paid_amount', 'confirmed_unpaid_amount'] as $field) {
            Guard::check($header[$field] === null, 'RETURN_APPROVAL_FIELDS');
        }
        $beneficiary = $hasRefund ? ($header['customer_id'] === null ? 'REFERENCE' : 'CUSTOMER') : null;
        if ($beneficiary === 'CUSTOMER') {
            Guard::check($header['beneficiary_kind'] === 'CUSTOMER' && $header['beneficiary_key'] === $header['customer_id'] && $header['recipient_reference'] === null, 'RETURN_APPROVAL_BENEFICIARY');
        } elseif ($beneficiary === 'REFERENCE') {
            Guard::check($header['beneficiary_kind'] === 'REFERENCE' && is_string($header['recipient_reference']) && trim($header['recipient_reference']) !== ''
                && $header['beneficiary_key'] === $header['recipient_reference'], 'RETURN_APPROVAL_BENEFICIARY');
        } else {
            Guard::check($header['beneficiary_kind'] === null && $header['beneficiary_key'] === null && $header['recipient_reference'] === null, 'RETURN_APPROVAL_BENEFICIARY');
        }
        Guard::utc($header['approved_at']);
        Guard::check($staged ? $header['posted_at'] === null : $header['posted_at'] === $header['approved_at'], 'RETURN_APPROVAL_TIME');
        $cContext = $manifest['context'];
        $shift = $this->rows->row('shifts', $header['posting_shift_id'], $connection, $lock);
        $cash = $this->rows->row('cash_sessions', $header['posting_cash_session_id'], $connection, $lock);
        Guard::check(($cContext['schema'] ?? null) === 2 && ($cContext['site_id'] ?? null) === $header['site_id']
            && ($cContext['shift']['id'] ?? null) === $header['posting_shift_id'] && ($cContext['shift']['period_id'] ?? null) === $header['posting_period_id']
            && ($cContext['shift']['mode'] ?? null) === 'STOCK_AND_CASH' && ($cContext['shift']['status'] ?? null) === 'OPEN'
            && ($cContext['cash']['id'] ?? null) === $header['posting_cash_session_id'] && ($cContext['cash']['state'] ?? null) === 'OPEN'
            && $shift['site_id'] === $header['site_id'] && $shift['business_period_id'] === $header['posting_period_id']
            && $cash['site_id'] === $header['site_id'] && $cash['shift_id'] === $shift['id'] && $cash['business_period_id'] === $header['posting_period_id'], 'RETURN_APPROVAL_CONTEXT');
        $entryIds = $this->entries($header, $connection, $lock, $staged);
        $obligation = $this->obligation($header, $connection, $lock, $staged);
        $ids = RefundLockIds::merge($registration->lockIds, $basis['lock_ids'], ['site_id' => $header['site_id'],
            'resolution_ids' => [$header['id'], ...array_column($prior, 'id')], 'account_ids' => $entryIds,
            'obligation_ids' => $obligation === null ? [] : [$obligation['id']],
            'cash_session_ids' => [$header['posting_cash_session_id']]]);

        return new ReturnResolutionSnapshot([...$before, 'resolution' => $header, 'obligation' => $obligation], $ids);
    }

    /** @param array<string,mixed> $header
     * @param  list<array<string,mixed>>  $prior
     */
    private function approved(array $header, array $prior, string $connection, bool $lock, ?CurrentRefundClaim $current,
        bool $staged = false): ReturnResolutionSnapshot
    {
        $registration = $this->registration($header, $connection, $lock, $current);
        $manifest = $header['approval_manifest'];
        Guard::check(is_array($manifest) && ($manifest['schema'] ?? null) === 1 && is_array($manifest['source'] ?? null)
            && is_array($manifest['facts'] ?? null) && is_array($manifest['evidence'] ?? null) && is_array($manifest['context'] ?? null)
            && is_array($manifest['plan'] ?? null) && is_string($manifest['preview_fingerprint'] ?? null)
            && is_array($header['normalized_approval']), 'RETURN_APPROVAL_PROOF');
        $input = ReturnApprovalData::from($header['normalized_approval'])->payload();
        Guard::check(Guard::same($input, $header['normalized_approval']) && $input['resolution_id'] === $header['id']
            && $input['expected_version'] === 1 && $input['expected_shift_id'] === $header['posting_shift_id'], 'RETURN_APPROVAL_PROOF');
        $before = $manifest['source'];
        Guard::check(($before['schema'] ?? null) === 1 && is_array($before['resolution'] ?? null) && is_array($before['sale'] ?? null)
            && is_array($before['payment_basis'] ?? null) && array_key_exists('account', $before)
            && ($before['account'] === null || is_array($before['account']))
            && Guard::same($before['source'] ?? [], $registration->body) && Guard::same($before['prior_resolutions'] ?? [], $prior)
            && ($before['obligation'] ?? null) === null, 'RETURN_APPROVAL_PROOF');
        $this->pending($before['resolution']);
        foreach (['id', 'code', 'site_id', 'sale_id', 'source_kind', 'source_id', 'sale_return_id', 'sale_correction_id', 'correction_type',
            'source_shift_id', 'source_period_id', 'created_by', 'create_request_result_id', 'basis_kind', 'sale_settlement_snapshot_id',
            'payment_receipt_id', 'customer_id', 'source_version', 'source_fingerprint', 'return_value', 'source_manifest', 'reason', 'created_at'] as $field) {
            Guard::check($before['resolution'][$field] === $header[$field], 'RETURN_APPROVAL_PROOF');
        }
        $basis = $this->payments->read($header['sale_id'], $connection, $lock, $input['expected_effective_source_version']);
        Guard::check(Guard::same($before['payment_basis'], $basis['payment_basis']), 'RETURN_PAYMENT_HISTORY');
        $sale = $this->sale($registration, $prior, $connection, $lock, $current, $before['sale']);
        Guard::check(Guard::same($sale, $before['sale']), 'RETURN_APPROVAL_SALE');
        $account = $before['account'];
        $this->account($account, $header, $connection, $lock);
        $approval = ReturnApprovalData::from($input);
        $beforeState = new ReturnResolutionSnapshot($before, $registration->lockIds);
        Guard::check(count($manifest['evidence']) === 2 && array_diff(array_keys($manifest['evidence']), ['receipts', 'opening']) === [] && is_array($manifest['evidence']['receipts']), 'RETURN_APPROVAL_EVIDENCE');
        Guard::check(array_is_list($manifest['evidence']['receipts']), 'RETURN_APPROVAL_EVIDENCE');
        $capturedReceipts = [];
        foreach ($manifest['evidence']['receipts'] as $receipt) {
            Guard::check(is_array($receipt), 'RETURN_APPROVAL_EVIDENCE');
            $capturedReceipts[] = $receipt;
        }
        $this->evidence->captured($beforeState, $approval, $capturedReceipts, $connection, $lock);
        Guard::check(array_key_exists('opening', $manifest['evidence']) && ($manifest['evidence']['opening'] === null || is_array($manifest['evidence']['opening'])), 'RETURN_APPROVAL_EVIDENCE');
        $payment = $this->payment($beforeState, $approval, $manifest['evidence']['opening'], $connection, $lock);
        $facts = ['source' => ['id' => $header['id'], 'site_id' => $header['site_id'], 'sale_id' => $header['sale_id'], 'kind' => $header['source_kind'],
            'status' => 'PENDING_REVIEW', 'value' => $header['return_value'], 'unresolved_value' => $header['return_value'], 'version' => 1, 'expected_version' => 1],
            'sale' => array_intersect_key($sale, array_flip(['id', 'site_id', 'kind', 'customer_id', 'value', 'received_value', 'prior_refund_amount', 'prior_debt_cancel_amount'])),
            'payment' => $payment, 'confirmation' => ['paid_total' => $input['confirmed_remaining_paid_amount'], 'unpaid_total' => $input['confirmed_remaining_unpaid_amount'],
                'confirmed_paid_amount' => $input['confirmed_paid_amount'], 'confirmed_unpaid_amount' => $input['confirmed_unpaid_amount'], 'refund_amount' => $input['refund_amount'],
                'debt_cancel_amount' => $input['debt_cancel_amount'], 'reason' => $input['reason'], 'evidence_note' => $input['evidence_note']],
            'account' => $account === null ? null : ['id' => $account['id'], 'site_id' => $account['site_id'], 'customer_id' => $account['customer_id'],
                'status' => $account['initialization_status'] === 'READY' ? 'READY' : 'PENDING', 'balance' => $account['balance'],
                'version' => $account['version'], 'expected_version' => $input['expected_account_version'], 'sequence' => $account['last_sequence']]];
        Guard::check($input['expected_effective_source_version'] === $before['payment_basis']['effective_source_version']
            && $input['expected_account_version'] === ($account['version'] ?? null) && Guard::same($facts, $manifest['facts']), 'RETURN_APPROVAL_FACTS');
        $plan = $this->math->resolution($facts);
        Guard::check(Guard::same($plan, $manifest['plan']), 'RETURN_APPROVAL_PLAN');
        $this->decision($header, $input, $facts, $plan, $staged);
        $this->context($header, $before, $manifest, $input, $plan, $connection, $lock);
        $entryIds = $this->entries($header, $connection, $lock, $staged);
        $obligation = $this->obligation($header, $connection, $lock, $staged);
        $claim = $this->rows->row('request_results', $header['approve_request_result_id'], $connection, $lock);
        if ($staged) {
            Guard::check($current !== null && $current->permits($claim, $header, 'approve_request_result_id', Results::APPROVE, $header['approved_by'])
                && $claim['payload_hash'] === $this->payloads->hash(['site_id' => $header['site_id'], 'payload' => $input]), 'RETURN_STAGED_ENTRY');
        } else {
            $this->claims->claim($header, [$claim['id'] => $claim], 'approve_request_result_id', Results::APPROVE, $header['approved_by'],
                $header['id'], Results::fromSourceFacts($header, Results::APPROVE), $this->payloads->hash(['site_id' => $header['site_id'], 'payload' => $input]), $current);
        }
        $ids = RefundLockIds::merge($registration->lockIds, $basis['lock_ids'], ['site_id' => $header['site_id'],
            'resolution_ids' => [$header['id'], ...array_column($prior, 'id')], 'account_ids' => $entryIds,
            'obligation_ids' => $obligation === null ? [] : [$obligation['id']], 'receipt_ids' => $input['evidence_receipt_ids'],
            'cash_session_ids' => [$header['posting_cash_session_id']]]);

        return new ReturnResolutionSnapshot([...$before, 'resolution' => $header, 'obligation' => $obligation], $ids);
    }

    /** @param array<string,mixed> $header */
    private function pending(array $header): void
    {
        Guard::check($header['status'] === 'PENDING_REVIEW' && $header['version'] === 1, 'RETURN_PENDING_PROOF');
        foreach (['approved_by', 'approve_request_result_id', 'approved_at', 'posted_at', 'posting_shift_id', 'posting_period_id', 'posting_cash_session_id',
            'beneficiary_kind', 'beneficiary_key', 'recipient_reference', 'refund_amount', 'debt_cancel_amount', 'debt_signed_amount', 'debt_entry_id',
            'refund_obligation_id', 'approval_manifest', 'normalized_approval', 'effective_sale_total', 'effective_paid_amount', 'effective_credit_amount',
            'effective_source_version', 'prior_refund_amount', 'prior_debt_cancel_amount', 'account_balance_before', 'account_balance_after',
            'account_version_before', 'account_version_after', 'account_sequence_before', 'account_sequence_after', 'opening_receivable_id',
            'legacy_opening_amount', 'legacy_sale_unpaid_cap', 'legacy_prior_sale_debt_cancel', 'legacy_prior_opening_debt_cancel', 'legacy_evidence_note',
            'confirmed_remaining_paid_amount', 'confirmed_remaining_unpaid_amount', 'confirmed_paid_amount', 'confirmed_unpaid_amount', 'evidence_refs', 'evidence_note'] as $field) {
            Guard::check(array_key_exists($field, $header) && $header[$field] === null, 'RETURN_PENDING_PROOF');
        }
    }

    /** @param list<array<string,mixed>> $prior
     * @param  array<string,mixed>|null  $captured
     * @return array<string,mixed>
     */
    private function sale(ReturnRegistrationFacts $registration, array $prior, string $connection, bool $lock,
        ?CurrentRefundClaim $current, ?array $captured = null): array
    {
        $body = $registration->body;
        $sale = $this->rows->row('sales', $body['sale_id'], $connection, $lock);
        $sources = [];
        if ($captured !== null) {
            Guard::check(is_array($captured['stock_sources'] ?? null) && array_is_list($captured['stock_sources'])
                && is_string($captured['stock_fingerprint'] ?? null), 'RETURN_APPROVAL_SALE');
            $sources = $captured['stock_sources'];
        } else {
            foreach ($this->rows->read('sale_returns', $connection, ['sale_id' => $sale['id'], 'status' => 'POSTED'], lock: $lock) as $row) {
                $sources[] = ['source_kind' => 'RETURN', 'source_id' => $row['id']];
            }
            foreach ($this->rows->read('sale_corrections', $connection, ['sale_id' => $sale['id'], 'status' => 'POSTED', 'type' => 'VOID'], lock: $lock) as $row) {
                $sources[] = ['source_kind' => 'VOID', 'source_id' => $row['id']];
            }
        }
        $proved = [];
        $received = BigInteger::zero();
        $hasTarget = false;
        $stockManifest = $captured === null
            ? $this->stock->completePrefix($body['source_kind'], $body['source_id'], $connection, $lock, $current)
            : $this->stock->historicalPrefix($body['source_kind'], $body['source_id'], $captured['stock_fingerprint'], $connection, $lock, $current);
        $prefix = $stockManifest['prefix'];
        foreach ($sources as $source) {
            Guard::check(is_array($source) && in_array($source['source_kind'] ?? null, ['RETURN', 'VOID'], true) && Guard::uuid($source['source_id'] ?? null), 'RETURN_APPROVAL_SALE');
            $proof = $this->stock->read($source['source_kind'], $source['source_id'], $connection, $lock, $current);
            Guard::check($proof->body['sale_id'] === $sale['id'], 'RETURN_APPROVAL_SALE');
            $key = $source['source_kind'].'|'.$source['source_id'];
            Guard::check(! isset($proved[$key]), 'RETURN_APPROVAL_SALE');
            $proved[$key] = array_intersect_key($proof->body, array_flip(['source_kind', 'source_id', 'source_fingerprint', 'return_value']));
            $received = $received->plus($proof->body['return_value']);
            $hasTarget = $hasTarget || ($source['source_kind'] === $body['source_kind'] && $source['source_id'] === $body['source_id']);
        }
        $prefixSources = [...array_map(static fn (array $row): string => 'RETURN|'.$row['id'], $prefix['returns']),
            ...array_map(static fn (array $row): string => 'VOID|'.$row['id'], array_values(array_filter($prefix['corrections'], static fn (array $row): bool => $row['type'] === 'VOID')))];
        sort($prefixSources, SORT_STRING);
        $observedSources = array_keys($proved);
        sort($observedSources, SORT_STRING);
        Guard::check($hasTarget && $prefixSources === $observedSources, 'RETURN_APPROVAL_SALE');
        ksort($proved, SORT_STRING);
        $value = Guard::money($sale['total_amount']);
        foreach ($prefix['corrections'] as $correction) {
            if ($correction['type'] === 'PRICE') {
                $value = $value->plus($correction['total_revenue_delta']);
            }
        }
        $f = BigInteger::zero();
        $c = BigInteger::zero();
        foreach ($prior as $decision) {
            $f = $f->plus(Guard::money($decision['refund_amount']));
            $c = $c->plus(Guard::money($decision['debt_cancel_amount']));
        }

        return ['id' => $sale['id'], 'site_id' => $sale['site_id'], 'kind' => $sale['sale_kind'], 'customer_id' => $sale['customer_id'],
            'value' => (string) $value, 'received_value' => (string) $received, 'prior_refund_amount' => (string) $f,
            'prior_debt_cancel_amount' => (string) $c, 'stock_sources' => array_values($proved), 'stock_fingerprint' => $this->payloads->hash($stockManifest)];
    }

    /** @param array<string,mixed>|null $account
     * @param  array<string,mixed>  $header
     */
    private function account(?array $account, array $header, string $connection, bool $lock): void
    {
        if ($account === null) {
            return;
        }
        $actual = $this->rows->row('customer_site_accounts', $account['id'], $connection, $lock);
        Guard::check($account['site_id'] === $header['site_id'] && $account['customer_id'] === $header['customer_id']
            && $actual['site_id'] === $account['site_id'] && $actual['customer_id'] === $account['customer_id']
            && $actual['initialization_status'] === 'READY' && $account['initialization_status'] === 'READY'
            && Guard::version($actual['version']) >= Guard::version($account['version'])
            && Guard::sequence($actual['last_sequence'])->isGreaterThanOrEqualTo(Guard::sequence($account['last_sequence'])), 'RETURN_ACCOUNT_HISTORY');
        Guard::money($account['balance']);
    }

    /** @param array<string,mixed>|null $opening
     * @return array<string,mixed>
     */
    private function payment(ReturnResolutionSnapshot $before, ReturnApprovalData $approval, ?array $opening, string $connection, bool $lock): array
    {
        $basis = $before->body['payment_basis'];
        $input = $approval->values;
        if ($basis['mode'] === 'KNOWN_PAYMENT') {
            Guard::check($opening === null && $input['opening_receivable_id'] === null && $input['legacy_sale_unpaid_cap'] === null
                && $input['legacy_evidence_note'] === null, 'RETURN_PAYMENT_HISTORY');

            return ['mode' => 'KNOWN_PAYMENT', 'effective_paid' => $basis['effective_paid_amount'], 'effective_credit' => $basis['effective_credit_amount'],
                'old_debt_collection' => $basis['old_debt_collection_amount']];
        }
        if ($input['debt_cancel_amount'] === '0' && $before->body['sale']['prior_debt_cancel_amount'] === '0') {
            Guard::check($opening === null && $input['opening_receivable_id'] === null && $input['legacy_sale_unpaid_cap'] === null, 'RETURN_PAYMENT_HISTORY');

            return ['mode' => 'LEGACY_PAID_EVIDENCE', 'evidence_note' => $input['legacy_evidence_note'] ?? $input['evidence_note']];
        }
        Guard::check($opening !== null, 'RETURN_OPENING_EVIDENCE_REQUIRED');
        $proof = $this->legacy->captured($before, $approval, $before->body['account'], $opening, $connection, $lock);
        $total = BigInteger::zero();
        foreach ($proof['prior_cancellations'] as $row) {
            $total = $total->plus($row['debt_cancel_amount']);
        }

        return ['mode' => 'LEGACY_OPENING', 'opening' => ['id' => $proof['opening']['id'], 'site_id' => $proof['opening']['site_id'],
            'customer_id' => $proof['opening']['customer_id'], 'amount' => $proof['opening']['opening_amount'], 'status' => 'POSTED'],
            'sale_id' => $before->body['sale']['id'], 'evidenced_original_unpaid' => $input['legacy_sale_unpaid_cap'],
            'prior_opening_cancellations' => (string) $total, 'evidence_note' => $input['legacy_evidence_note']];
    }

    /** @param array<string,mixed> $h
     * @param  array<string,mixed>  $input
     * @param  array<string,mixed>  $facts
     * @param  array<string,mixed>  $p
     */
    private function decision(array $h, array $input, array $facts, array $p, bool $staged): void
    {
        Guard::check($h['status'] === ($staged ? 'POSTING' : $p['status']) && $h['version'] === ($staged ? 1 : 2)
            && $h['refund_amount'] === $p['refund_amount'] && $h['debt_cancel_amount'] === $p['debt_cancel_amount']
            && $h['effective_sale_total'] === $facts['sale']['value'] && $h['prior_refund_amount'] === $facts['sale']['prior_refund_amount']
            && $h['prior_debt_cancel_amount'] === $facts['sale']['prior_debt_cancel_amount'] && $h['effective_source_version'] === $input['expected_effective_source_version']
            && $h['evidence_note'] === $input['evidence_note'] && Guard::same($h['evidence_refs'] ?? [], $input['evidence_receipt_ids']), 'RETURN_APPROVAL_FIELDS');
        foreach (['confirmed_remaining_paid_amount', 'confirmed_remaining_unpaid_amount', 'confirmed_paid_amount', 'confirmed_unpaid_amount'] as $field) {
            Guard::check($h[$field] === $input[$field], 'RETURN_APPROVAL_FIELDS');
        }
        $known = $facts['payment']['mode'] === 'KNOWN_PAYMENT';
        Guard::check($h['effective_paid_amount'] === ($known ? $facts['payment']['effective_paid'] : null)
            && $h['effective_credit_amount'] === ($known ? $facts['payment']['effective_credit'] : null), 'RETURN_APPROVAL_FIELDS');
        $debt = $p['create_debt_entry'];
        $account = $facts['account'];
        foreach (['balance', 'version', 'sequence'] as $field) {
            Guard::check($h['account_'.$field.'_before'] === ($debt ? $account[$field] : null)
                && $h['account_'.$field.'_after'] === ($debt ? $p['account_'.$field.'_after'] : null), 'RETURN_APPROVAL_FIELDS');
        }
        Guard::check($h['account_id'] === ($account['id'] ?? $h['source_manifest']['payment_basis']['account_id'])
            && $h['debt_signed_amount'] === ($debt ? $p['account_delta'] : null), 'RETURN_APPROVAL_FIELDS');
        $legacy = $debt && $facts['payment']['mode'] === 'LEGACY_OPENING';
        $expected = ['opening_receivable_id' => $legacy ? $facts['payment']['opening']['id'] : null,
            'legacy_opening_amount' => $legacy ? $facts['payment']['opening']['amount'] : null,
            'legacy_sale_unpaid_cap' => $legacy ? $facts['payment']['evidenced_original_unpaid'] : null,
            'legacy_prior_sale_debt_cancel' => $legacy ? $facts['sale']['prior_debt_cancel_amount'] : null,
            'legacy_prior_opening_debt_cancel' => $legacy ? $facts['payment']['prior_opening_cancellations'] : null,
            'legacy_evidence_note' => $legacy ? $input['legacy_evidence_note'] : null];
        foreach ($expected as $field => $value) {
            Guard::check($h[$field] === $value, 'RETURN_APPROVAL_FIELDS');
        }
        $beneficiary = $p['create_obligation'] ? ($h['customer_id'] === null ? 'REFERENCE' : 'CUSTOMER') : null;
        $recipient = $beneficiary === 'REFERENCE' ? $input['recipient_reference'] : null;
        Guard::check($h['beneficiary_kind'] === $beneficiary && $h['recipient_reference'] === $recipient
            && $h['beneficiary_key'] === ($beneficiary === 'CUSTOMER' ? $h['customer_id'] : $recipient), 'RETURN_APPROVAL_BENEFICIARY');
        Guard::utc($h['approved_at']);
        Guard::check($staged ? $h['posted_at'] === null : $h['posted_at'] === $h['approved_at'], 'RETURN_APPROVAL_TIME');
    }

    /** @param array<string,mixed> $h
     * @param  array<string,mixed>  $before
     * @param  array<string,mixed>  $manifest
     * @param  array<string,mixed>  $input
     * @param  array<string,mixed>  $plan
     */
    private function context(array $h, array $before, array $manifest, array $input, array $plan, string $connection, bool $lock): void
    {
        $c = $manifest['context'];
        $shift = $this->rows->row('shifts', $h['posting_shift_id'], $connection, $lock);
        $cash = $this->rows->row('cash_sessions', $h['posting_cash_session_id'], $connection, $lock);
        Guard::check(($c['schema'] ?? null) === 1 && ($c['site_id'] ?? null) === $h['site_id']
            && ($c['source_fingerprint'] ?? null) === $this->payloads->hash($before)
            && ($c['shift']['id'] ?? null) === $h['posting_shift_id'] && ($c['shift']['period_id'] ?? null) === $h['posting_period_id']
            && ($c['shift']['mode'] ?? null) === 'STOCK_AND_CASH' && ($c['shift']['status'] ?? null) === 'OPEN'
            && ($c['cash']['id'] ?? null) === $h['posting_cash_session_id'] && ($c['cash']['state'] ?? null) === 'OPEN'
            && Guard::same($c['evidence'] ?? [], $manifest['evidence']) && $shift['site_id'] === $h['site_id']
            && $shift['business_period_id'] === $h['posting_period_id'] && $cash['site_id'] === $h['site_id']
            && $cash['shift_id'] === $shift['id'] && $cash['business_period_id'] === $h['posting_period_id'], 'RETURN_APPROVAL_CONTEXT');
        $expected = $this->payloads->hash(['purpose' => 'APPROVAL', 'actor' => $h['approved_by'], 'site' => $h['site_id'], 'document' => $h['id'],
            'shift' => $h['posting_shift_id'], 'input' => $this->payloads->hash($input), 'source' => $this->payloads->hash($before),
            'context' => $this->payloads->hash($c), 'plan' => $this->payloads->hash($plan)]);
        Guard::check($manifest['preview_fingerprint'] === $expected, 'RETURN_APPROVAL_CONTEXT');
    }

    /** @param array<string,mixed> $h
     * @return list<string>
     */
    private function entries(array $h, string $connection, bool $lock, bool $staged): array
    {
        $entries = $this->rows->query($this->rows->connection($connection)->table('receivable_entries')->where(fn ($q) => $q
            ->where('return_financial_resolution_id', $h['id'])->orWhere(fn ($q) => $q->where('source_type', 'RETURN_FINANCIAL_RESOLUTION')->where('source_id', $h['id']))), $lock);
        if ($h['debt_cancel_amount'] === '0' || $staged) {
            Guard::check($entries === [] && $h['debt_entry_id'] === null, 'RETURN_DEBT_ENTRY');

            return [];
        }
        Guard::check(count($entries) === 1, 'RETURN_DEBT_ENTRY');
        $e = $entries[0];
        Guard::check($h['debt_entry_id'] === $e['id'] && $e['return_financial_resolution_id'] === $h['id']
            && $e['source_type'] === 'RETURN_FINANCIAL_RESOLUTION' && $e['source_id'] === $h['id']
            && $e['source_leg'] === 'RETURN_DEBT_CANCEL' && $e['entry_type'] === 'RETURN_DEBT_CANCEL'
            && $e['account_id'] === $h['account_id'] && $e['customer_id'] === $h['customer_id'] && $e['site_id'] === $h['site_id']
            && $e['signed_amount'] === $h['debt_signed_amount'] && $e['balance_before'] === $h['account_balance_before']
            && $e['balance_after'] === $h['account_balance_after'] && $e['sequence'] === $h['account_sequence_after']
            && $e['actor_id'] === $h['approved_by'] && $e['shift_id'] === $h['posting_shift_id'] && $e['business_period_id'] === $h['posting_period_id'], 'RETURN_DEBT_ENTRY');
        foreach (['opening_receivable_id', 'payment_receipt_id', 'sale_settlement_snapshot_id', 'receivable_adjustment_id', 'settlement_correction_id', 'settlement_correction_effect_id', 'correction_effect_no', 'reversal_of_id'] as $field) {
            Guard::check($e[$field] === null, 'RETURN_DEBT_ENTRY');
        }
        $account = $this->rows->row('customer_site_accounts', $h['account_id'], $connection, $lock);
        Guard::check($account['version'] >= $h['account_version_after'] && Guard::sequence($account['last_sequence'])->isGreaterThanOrEqualTo($h['account_sequence_after']), 'RETURN_DEBT_ENTRY');

        return [$h['account_id']];
    }

    /** @param array<string,mixed> $h
     * @return array<string,mixed>|null
     */
    private function obligation(array $h, string $connection, bool $lock, bool $staged): ?array
    {
        $rows = $this->rows->query($this->rows->connection($connection)->table('refund_obligations')->where(fn ($q) => $q
            ->where('return_financial_resolution_id', $h['id'])->orWhere(fn ($q) => $q->where('source_type', 'RETURN')->where('source_id', $h['id']))), $lock);
        if ($h['refund_amount'] === '0' || $staged) {
            Guard::check($rows === [] && $h['refund_obligation_id'] === null, 'RETURN_REFUND_OBLIGATION');

            return null;
        }
        Guard::check(count($rows) === 1, 'RETURN_REFUND_OBLIGATION');
        $creation = $this->creations->project($rows[0]);
        foreach (['site_id', 'sale_id', 'customer_id', 'approved_by', 'approved_at', 'beneficiary_kind', 'beneficiary_key', 'recipient_reference'] as $field) {
            Guard::check($creation[$field] === $h[$field], 'RETURN_REFUND_OBLIGATION');
        }
        Guard::check($creation['id'] === $h['refund_obligation_id'] && $creation['source_id'] === $h['id']
            && $creation['source_type'] === 'RETURN' && $creation['approved_amount'] === $h['refund_amount']
            && $creation['request_result_id'] === $h['approve_request_result_id'], 'RETURN_REFUND_OBLIGATION');

        return $creation;
    }

    /** @param array<string,mixed> $header
     * @return array<string,mixed>
     */
    private function descriptor(array $header): array
    {
        return ['id' => $header['id'], 'source_kind' => $header['source_kind'], 'source_id' => $header['source_id'],
            'refund_amount' => $header['refund_amount'], 'debt_cancel_amount' => $header['debt_cancel_amount'],
            'approval_fingerprint' => $this->payloads->hash($header['approval_manifest'])];
    }
}
