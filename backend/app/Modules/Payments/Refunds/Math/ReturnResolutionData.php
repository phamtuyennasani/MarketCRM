<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Math;

/** Proven server facts plus normalized admin confirmation. Never authoritative HTTP balances. */
final readonly class ReturnResolutionData
{
    /** @param array<string,mixed> $facts */
    private function __construct(public array $facts) {}

    /** @param array<string,mixed> $input */
    public static function from(array $input): self
    {
        $n = RefundNumbers::class;
        $n::shape($input, ['source', 'sale', 'payment', 'confirmation', 'account'], 'input');
        $source = $n::shape($input['source'], ['id', 'site_id', 'sale_id', 'kind', 'status', 'value', 'unresolved_value', 'version', 'expected_version'], 'source');
        foreach (['id', 'site_id', 'sale_id'] as $field) {
            $n::id($source[$field], 'source.'.$field);
        }
        $n::enum($source['kind'], ['RETURN', 'VOID'], 'source.kind');
        $n::enum($source['status'], ['PENDING_REVIEW', 'APPROVED_PENDING_PAYOUT', 'PARTIALLY_PAID', 'SETTLED'], 'source.status');
        foreach (['value', 'unresolved_value'] as $field) {
            $n::money($source[$field], 'source.'.$field);
        }
        foreach (['version', 'expected_version'] as $field) {
            $n::version($source[$field], 'source.'.$field);
        }
        $sale = $n::shape($input['sale'], ['id', 'site_id', 'kind', 'customer_id', 'value', 'received_value', 'prior_refund_amount', 'prior_debt_cancel_amount'], 'sale');
        $n::id($sale['id'], 'sale.id');
        $n::id($sale['site_id'], 'sale.site_id');
        $n::enum($sale['kind'], ['WHOLESALE', 'RETAIL'], 'sale.kind');
        if ($sale['customer_id'] !== null) {
            $n::id($sale['customer_id'], 'sale.customer_id');
        }
        if ($sale['kind'] === 'WHOLESALE' && $sale['customer_id'] === null) {
            throw new RefundError('REFUND_DATA_INVALID', 422, 'sale.customer_id');
        }
        foreach (['value', 'received_value', 'prior_refund_amount', 'prior_debt_cancel_amount'] as $field) {
            $n::money($sale[$field], 'sale.'.$field);
        }
        $payment = $input['payment'];
        $mode = is_array($payment) ? ($payment['mode'] ?? null) : null;
        if ($mode === 'KNOWN_PAYMENT') {
            $n::shape($payment, ['mode', 'effective_paid', 'effective_credit', 'old_debt_collection'], 'payment');
            foreach (['effective_paid', 'effective_credit', 'old_debt_collection'] as $field) {
                $n::money($payment[$field], 'payment.'.$field);
            }
        } elseif ($mode === 'LEGACY_PAID_EVIDENCE') {
            $n::shape($payment, ['mode', 'evidence_note'], 'payment');
            $n::text($payment['evidence_note'], 'payment.evidence_note');
        } elseif ($mode === 'LEGACY_OPENING') {
            $n::shape($payment, ['mode', 'opening', 'sale_id', 'evidenced_original_unpaid', 'prior_opening_cancellations', 'evidence_note'], 'payment');
            $opening = $n::shape($payment['opening'], ['id', 'site_id', 'customer_id', 'amount', 'status'], 'payment.opening');
            foreach (['id', 'site_id', 'customer_id'] as $field) {
                $n::id($opening[$field], 'payment.opening.'.$field);
            }
            $n::enum($opening['status'], ['POSTED'], 'payment.opening.status');
            $n::money($opening['amount'], 'payment.opening.amount');
            $n::id($payment['sale_id'], 'payment.sale_id');
            $n::money($payment['evidenced_original_unpaid'], 'payment.evidenced_original_unpaid');
            $n::money($payment['prior_opening_cancellations'], 'payment.prior_opening_cancellations');
            $n::text($payment['evidence_note'], 'payment.evidence_note');
        } else {
            throw new RefundError('RETURN_EVIDENCE_REQUIRED', 422, 'payment.mode');
        }
        $confirmation = $n::shape($input['confirmation'], ['paid_total', 'unpaid_total', 'confirmed_paid_amount', 'confirmed_unpaid_amount', 'refund_amount', 'debt_cancel_amount', 'reason', 'evidence_note'], 'confirmation');
        foreach (['paid_total', 'unpaid_total', 'confirmed_paid_amount', 'confirmed_unpaid_amount', 'refund_amount', 'debt_cancel_amount'] as $field) {
            $n::money($confirmation[$field], 'confirmation.'.$field);
        }
        $n::text($confirmation['reason'], 'confirmation.reason');
        $n::text($confirmation['evidence_note'], 'confirmation.evidence_note');
        if ($input['account'] !== null) {
            $account = $n::shape($input['account'], ['id', 'site_id', 'customer_id', 'status', 'balance', 'version', 'expected_version', 'sequence'], 'account');
            foreach (['id', 'site_id', 'customer_id'] as $field) {
                $n::id($account[$field], 'account.'.$field);
            }
            $n::enum($account['status'], ['READY', 'PENDING'], 'account.status');
            $n::money($account['balance'], 'account.balance');
            $n::version($account['version'], 'account.version');
            $n::version($account['expected_version'], 'account.expected_version');
            $n::sequence($account['sequence'], 'account.sequence');
        }

        return new self($input);
    }
}
