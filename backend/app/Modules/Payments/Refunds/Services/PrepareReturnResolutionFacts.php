<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Services;

use App\Modules\Payments\Refunds\Data\RefundLockIds;
use App\Modules\Payments\Refunds\Data\ReturnApprovalData;
use App\Modules\Payments\Refunds\Data\ReturnResolutionSnapshot;
use App\Modules\Payments\Refunds\Queries\RefundRows;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;

/** Trusted source facts and explicit confirmation; client balances never replace observed balances. */
final class PrepareReturnResolutionFacts
{
    public function __construct(private RefundRows $rows, private ReturnApprovalEvidence $evidence, private LegacyReturnOpening $legacy) {}

    /** @return array<string,mixed> */
    public function make(ReturnResolutionSnapshot $snapshot, ReturnApprovalData $approval, string $connection = 'mysql_report', bool $lock = false): array
    {
        $this->rows->connection($connection);
        $body = $snapshot->body;
        $input = $approval->values;
        $resolution = $body['resolution'];
        $sale = $body['sale'];
        $basis = $body['payment_basis'];
        Guard::check($input['resolution_id'] === $resolution['id'], 'RETURN_RESOLUTION_SCOPE');
        Guard::check($input['expected_effective_source_version'] === $basis['effective_source_version'], 'RETURN_PAYMENT_SOURCE_CHANGED');
        Guard::check(in_array($basis['mode'], ['KNOWN_PAYMENT', 'LEGACY'], true), 'RETURN_PAYMENT_BASIS_MISSING');
        if ($basis['mode'] === 'KNOWN_PAYMENT') {
            Guard::check($input['opening_receivable_id'] === null && $input['legacy_sale_unpaid_cap'] === null
                && $input['legacy_evidence_note'] === null, 'RETURN_UNUSED_OPENING_EVIDENCE');
        }
        $this->evidence->read($snapshot, $approval, $connection, $lock);
        $account = $this->account($snapshot, $connection, $lock);
        Guard::check($input['expected_account_version'] === ($account['version'] ?? null), 'RETURN_ACCOUNT_CHANGED');
        $payment = $basis['mode'] === 'KNOWN_PAYMENT'
            ? ['mode' => 'KNOWN_PAYMENT', 'effective_paid' => $basis['effective_paid_amount'],
                'effective_credit' => $basis['effective_credit_amount'], 'old_debt_collection' => $basis['old_debt_collection_amount']]
            : $this->legacy->payment($snapshot, $approval, $account, $connection, $lock);
        $facts = ['source' => ['id' => $resolution['id'], 'site_id' => $resolution['site_id'], 'sale_id' => $resolution['sale_id'],
            'kind' => $resolution['source_kind'], 'status' => $resolution['status'], 'value' => $resolution['return_value'],
            'unresolved_value' => $resolution['return_value'], 'version' => $resolution['version'], 'expected_version' => $input['expected_version']],
            'sale' => ['id' => $sale['id'], 'site_id' => $sale['site_id'], 'kind' => $sale['kind'], 'customer_id' => $sale['customer_id'],
                'value' => $sale['value'], 'received_value' => $sale['received_value'], 'prior_refund_amount' => $sale['prior_refund_amount'],
                'prior_debt_cancel_amount' => $sale['prior_debt_cancel_amount']], 'payment' => $payment,
            'confirmation' => ['paid_total' => $input['confirmed_remaining_paid_amount'], 'unpaid_total' => $input['confirmed_remaining_unpaid_amount'],
                'confirmed_paid_amount' => $input['confirmed_paid_amount'], 'confirmed_unpaid_amount' => $input['confirmed_unpaid_amount'],
                'refund_amount' => $input['refund_amount'], 'debt_cancel_amount' => $input['debt_cancel_amount'],
                'reason' => $input['reason'], 'evidence_note' => $input['evidence_note']],
            'account' => $account === null ? null : ['id' => $account['id'], 'site_id' => $account['site_id'], 'customer_id' => $account['customer_id'],
                'status' => $account['initialization_status'] === 'READY' ? 'READY' : 'PENDING', 'balance' => $account['balance'],
                'version' => $account['version'], 'expected_version' => $input['expected_account_version'], 'sequence' => $account['last_sequence']]];

        return $facts;
    }

    /**
     * Discovery proves evidence before sorted customer/account locks. No selected graph may add a late account.
     *
     * @return array<string,mixed>
     */
    public function discovery(ReturnResolutionSnapshot $snapshot, ReturnApprovalData $approval, string $connection = 'mysql_report'): array
    {
        $account = $this->account($snapshot, $connection, false);
        $accountIds = ['site_id' => $snapshot->body['resolution']['site_id'],
            'account_ids' => $account === null ? [] : [$account['id']],
            'customer_ids' => $account === null ? [] : [$account['customer_id']]];

        return RefundLockIds::merge($accountIds, $this->evidence->discovery($snapshot, $approval, $connection),
            $this->legacy->discovery($snapshot, $approval, $account, $connection));
    }

    /**
     * Immutable evidence sidecar; tokens and approval history bind these verified versions.
     *
     * @return array<string,mixed>
     */
    public function evidence(ReturnResolutionSnapshot $snapshot, ReturnApprovalData $approval, string $connection = 'mysql_report', bool $lock = false): array
    {
        return ['receipts' => $this->evidence->read($snapshot, $approval, $connection, $lock),
            'opening' => $this->legacy->evidence($snapshot, $approval, $this->account($snapshot, $connection, $lock), $connection, $lock)];
    }

    /** @return array<string,mixed>|null */
    private function account(ReturnResolutionSnapshot $snapshot, string $connection, bool $lock): ?array
    {
        $sale = $snapshot->body['sale'];
        if ($sale['customer_id'] === null) {
            Guard::check($snapshot->body['account'] === null, 'RETURN_ACCOUNT_SCOPE');

            return null;
        }
        if ($snapshot->body['account'] === null && $snapshot->body['payment_basis']['mode'] === 'KNOWN_PAYMENT') {
            return null;
        }
        $accounts = $this->rows->read('customer_site_accounts', $connection,
            ['site_id' => $sale['site_id'], 'customer_id' => $sale['customer_id']], lock: $lock);
        Guard::check(count($accounts) <= 1, 'RETURN_ACCOUNT_SCOPE');
        $account = $accounts[0] ?? null;
        $observed = $snapshot->body['account'];
        if ($observed !== null) {
            Guard::check($account !== null && $account['id'] === $observed['id']
                && $account['version'] === $observed['version'] && $account['balance'] === $observed['balance']
                && $account['last_sequence'] === $observed['last_sequence'], 'RETURN_ACCOUNT_CHANGED');
        }

        return $account;
    }
}
