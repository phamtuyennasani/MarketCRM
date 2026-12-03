<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Math;

use Brick\Math\BigInteger;

final class CalculateReturnResolution
{
    /** @return array<string,mixed> */
    public function calculate(ReturnResolutionData $data): array
    {
        ['source' => $source, 'sale' => $sale, 'payment' => $payment, 'confirmation' => $confirmed, 'account' => $account] = $data->facts;
        if ($source['site_id'] !== $sale['site_id'] || $source['sale_id'] !== $sale['id']) {
            throw new RefundError('RETURN_SCOPE_MISMATCH');
        }
        if ($source['version'] !== $source['expected_version']) {
            throw new RefundError('RETURN_SOURCE_CHANGED', 409);
        }
        if ($source['status'] !== 'PENDING_REVIEW') {
            throw new RefundError('RETURN_ALREADY_RESOLVED', 409);
        }
        $money = static fn (array $row, string $key): BigInteger => BigInteger::of($row[$key]);
        $value = $money($source, 'value');
        $total = $money($sale, 'value');
        $priorF = $money($sale, 'prior_refund_amount');
        $priorC = $money($sale, 'prior_debt_cancel_amount');
        $prior = $priorF->plus($priorC);
        $received = $money($sale, 'received_value');
        if (! $value->isEqualTo($source['unresolved_value']) || $prior->plus($value)->isGreaterThan($received) || $received->isGreaterThan($total)) {
            throw new RefundError('RETURN_VALUE_LIMIT_EXCEEDED');
        }
        $remaining = $total->minus($prior);
        $f = $money($confirmed, 'refund_amount');
        $c = $money($confirmed, 'debt_cancel_amount');
        if (! $f->isEqualTo($confirmed['confirmed_paid_amount']) || ! $c->isEqualTo($confirmed['confirmed_unpaid_amount']) || ! $f->plus($c)->isEqualTo($value)) {
            throw new RefundError('RETURN_CONFIRMED_SPLIT_MISMATCH');
        }
        $paidTotal = $money($confirmed, 'paid_total');
        $unpaidTotal = $money($confirmed, 'unpaid_total');
        if (! $paidTotal->plus($unpaidTotal)->isEqualTo($remaining) || $f->isGreaterThan($paidTotal) || $c->isGreaterThan($unpaidTotal)) {
            throw new RefundError('RETURN_CONFIRMATION_LIMIT_EXCEEDED');
        }
        if ($payment['mode'] === 'KNOWN_PAYMENT') {
            if (! $money($payment, 'effective_paid')->plus($payment['effective_credit'])->isEqualTo($total)
                || ($sale['kind'] === 'RETAIL' && $payment['effective_credit'] !== '0')) {
                throw new RefundError('RETURN_PAYMENT_PROOF_INCONSISTENT');
            }
            $credit = $money($payment, 'effective_credit');
            if ($priorC->plus($c)->isGreaterThan($credit) || $unpaidTotal->plus($priorC)->isGreaterThan($credit)) {
                throw new RefundError('RETURN_CREDIT_LIMIT_EXCEEDED');
            }
            $paidFloor = BigInteger::max('0', $money($payment, 'effective_paid')->minus($priorF));
            if ($paidTotal->isLessThan($paidFloor)) {
                throw new RefundError('RETURN_PAID_EVIDENCE_CONFLICT');
            }
            $creditRemaining = $credit->minus($priorC)->minus($c);
            $openingRemaining = null;
        } elseif ($payment['mode'] === 'LEGACY_PAID_EVIDENCE') {
            if (! $c->isZero() || ! $priorC->isZero()) {
                throw new RefundError('RETURN_OPENING_EVIDENCE_REQUIRED');
            }
            $creditRemaining = null;
            $openingRemaining = null;
        } else {
            $opening = $payment['opening'];
            if ($sale['customer_id'] === null || $payment['sale_id'] !== $sale['id'] || $opening['site_id'] !== $sale['site_id']
                || $opening['customer_id'] !== $sale['customer_id']) {
                throw new RefundError('RETURN_OPENING_SCOPE_MISMATCH');
            }
            $credit = $money($payment, 'evidenced_original_unpaid');
            $openingPrior = $money($payment, 'prior_opening_cancellations');
            $openingAmount = $money($opening, 'amount');
            if ($credit->isGreaterThan($total) || $credit->isGreaterThan($openingAmount) || $openingPrior->isLessThan($priorC)
                || $priorC->plus($c)->isGreaterThan($credit) || $unpaidTotal->plus($priorC)->isGreaterThan($credit)
                || $openingPrior->plus($c)->isGreaterThan($openingAmount)) {
                throw new RefundError('RETURN_OPENING_LIMIT_EXCEEDED');
            }
            $creditRemaining = $credit->minus($priorC)->minus($c);
            $openingRemaining = (string) $openingAmount->minus($openingPrior)->minus($c);
        }
        if ($account !== null) {
            if ($account['site_id'] !== $sale['site_id'] || $account['customer_id'] !== $sale['customer_id']) {
                throw new RefundError('RETURN_ACCOUNT_SCOPE_MISMATCH');
            }
            if ($account['status'] !== 'READY') {
                throw new RefundError('RECEIVABLE_ACCOUNT_NOT_READY', 409);
            }
            if ($account['version'] !== $account['expected_version']) {
                throw new RefundError('RECEIVABLE_ACCOUNT_CHANGED', 409);
            }
        }
        if (! $c->isZero() && ($account === null || $c->isGreaterThan($account['balance']))) {
            throw new RefundError('RETURN_DEBT_CONFLICT', 409);
        }
        RefundNumbers::capacity($source['version'], 1, 'source.version');
        if (! $c->isZero()) {
            RefundNumbers::capacity($account['version'], 1, 'account.version');
            RefundNumbers::sequenceCapacity(BigInteger::of($account['sequence']), 1, 'account.sequence');
        }

        return ['refund_amount' => (string) $f, 'debt_cancel_amount' => (string) $c,
            'status' => $f->isZero() ? 'SETTLED' : 'APPROVED_PENDING_PAYOUT', 'obligation_amount' => (string) $f,
            'create_obligation' => ! $f->isZero(), 'create_debt_entry' => ! $c->isZero(),
            'account_delta' => $c->isZero() ? '0' : (string) $c->negated(),
            'account_balance_after' => $account === null ? null : (string) BigInteger::of($account['balance'])->minus($c),
            'account_version_after' => $account === null ? null : $account['version'] + ($c->isZero() ? 0 : 1),
            'account_sequence_after' => $account === null ? null : (string) BigInteger::of($account['sequence'])->plus($c->isZero() ? 0 : 1),
            'source_version_after' => $source['version'] + 1, 'sale_remaining_after' => (string) $remaining->minus($value),
            'confirmed_paid_remaining' => (string) $paidTotal->minus($f), 'confirmed_unpaid_remaining' => (string) $unpaidTotal->minus($c),
            'credit_limit_remaining' => $creditRemaining === null ? null : (string) $creditRemaining, 'opening_limit_remaining' => $openingRemaining,
            'cash_delta' => '0', 'stock_delta' => '0', 'revenue_delta' => '0'];
    }
}
