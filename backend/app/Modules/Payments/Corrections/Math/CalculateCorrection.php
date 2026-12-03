<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Math;

use Brick\Math\BigInteger;

/** PURE DRAFT. No ledger, source lookup, runtime, clock, framework bootstrap or database. */
final class CalculateCorrection
{
    public const string MAX_MONEY = '99999999999999999999';

    public function calculate(CorrectionData $data): CorrectionPlan
    {
        return $data->kind === 'CUSTOMER' ? $this->customer($data) : $this->amount($data);
    }

    private function customer(CorrectionData $data): CorrectionPlan
    {
        $q = $data->amount('amount');
        $available = $data->amount('available_amount');
        $wrong = $data->amount('wrong_debt');
        $correct = $data->amount('correct_debt');
        if ($q->isZero()) {
            throw new CorrectionError('CORRECTION_DATA_INVALID', 422, 'amount');
        }
        if ($data->facts['wrong_account_id'] === $data->facts['correct_account_id']) {
            throw new CorrectionError('CORRECTION_CUSTOMER_UNCHANGED', 422, 'correct_account_id');
        }
        if ($q->isGreaterThan($available)) {
            throw new CorrectionError('CORRECTION_AMOUNT_EXCEEDED', 409, 'amount');
        }
        $valid = BigInteger::min($q, $correct);
        $refund = $q->minus($valid);
        $wrongAfter = $this->stored($wrong->plus($q), 'wrong_debt_after');
        $correctAfter = $correct->minus($valid);
        $effects = [$this->effect($data->facts['wrong_account_id'], $wrong, $wrongAfter)];
        if (! $valid->isZero()) {
            $effects[] = $this->effect($data->facts['correct_account_id'], $correct, $correctAfter);
        }
        usort($effects, static fn (array $a, array $b): int => strcmp($a['account_id'], $b['account_id']));

        return new CorrectionPlan(['kind' => $data->kind, 'valid_collection' => (string) $valid, 'refund_amount' => (string) $refund,
            'remaining_attribution' => (string) $available->minus($q), 'wrong_debt_after' => (string) $wrongAfter,
            'correct_debt_after' => (string) $correctAfter, 'cash_delta' => '0', 'account_effects' => $effects],
            [$data->facts['wrong_account_id'], $data->facts['correct_account_id']]);
    }

    private function amount(CorrectionData $data): CorrectionPlan
    {
        $standalone = $data->kind === 'STANDALONE_AMOUNT';
        $retail = ! $standalone && $data->facts['sale_kind'] === 'RETAIL';
        $debt = $data->amount('debt');
        $oldCollection = $data->amount('prior_debt_collection');
        $oldRetained = $data->amount('prior_retained');
        $oldPaid = $standalone ? BigInteger::zero() : $data->amount('prior_paid');
        $oldCredit = $standalone ? BigInteger::zero() : $data->amount('prior_credit');
        $total = $standalone ? BigInteger::zero() : $data->amount('total');
        if (! $data->amount('existing_refund')->isZero()) {
            throw new CorrectionError('CORRECTION_REFUND_SOURCE_LOCKED');
        }
        if (! $oldRetained->isEqualTo($oldPaid->plus($oldCollection))
            || (! $standalone && (! $total->isEqualTo($oldPaid->plus($oldCredit)) || ! $oldPaid->isEqualTo(BigInteger::min($oldRetained, $total))))
            || ($retail && (! $debt->isZero() || ! $oldCredit->isZero() || ! $oldCollection->isZero() || $data->facts['account_id'] !== null))) {
            throw new CorrectionError('CORRECTION_SOURCE_INVALID');
        }
        $tendered = $data->amount('amount_tendered');
        $change = $data->amount('historical_change');
        if ($change->isGreaterThan($tendered)) {
            throw new CorrectionError('CORRECTION_FACT_INVALID', 422, 'historical_change');
        }
        $retained = $tendered->minus($change);
        $paid = $standalone ? BigInteger::zero() : BigInteger::min($retained, $total);
        $credit = $standalone ? BigInteger::zero() : $total->minus($paid);
        if ($retail && ! $credit->isZero()) {
            throw new CorrectionError('RETAIL_SETTLEMENT_INCOMPLETE', 422, 'amount_tendered');
        }
        // This may exceed storage precision, but is never itself persisted.
        $debtBeforeCollection = $debt->plus($oldCollection)->plus($credit->minus($oldCredit));
        if ($debtBeforeCollection->isNegative()) {
            throw new CorrectionError('CORRECTION_DEBT_CONFLICT');
        }
        $collection = $retail ? BigInteger::zero() : BigInteger::min($retained->minus($paid), $debtBeforeCollection);
        $refund = $retained->minus($paid)->minus($collection);
        $debtAfter = $this->stored($debtBeforeCollection->minus($collection), 'debt_after');
        $effects = [];
        if (! $debtAfter->isEqualTo($debt)) {
            $effects[] = $this->effect($data->facts['account_id'], $debt, $debtAfter);
        }

        return new CorrectionPlan(['kind' => $data->kind, 'amount_tendered' => (string) $tendered, 'historical_change' => (string) $change,
            'retained_before' => (string) $oldRetained, 'retained_after' => (string) $retained,
            'paid_after' => (string) $paid, 'credit_after' => (string) $credit, 'debt_collection_after' => (string) $collection,
            'refund_amount' => (string) $refund, 'debt_after' => (string) $debtAfter,
            'cash_delta' => (string) $retained->minus($oldRetained), 'current_sale_delta' => (string) $paid->minus($oldPaid),
            'debt_collection_delta' => (string) $collection->minus($oldCollection), 'refund_delta' => (string) $refund,
            'account_effects' => $effects], $retail ? [] : [$data->facts['account_id']]);
    }

    private function stored(BigInteger $amount, string $field): BigInteger
    {
        if ($amount->isNegative() || $amount->isGreaterThan(self::MAX_MONEY)) {
            throw new CorrectionError('PAYMENT_LIMIT_EXCEEDED', 422, $field);
        }

        return $amount;
    }

    /** @return array{account_id:string,signed_amount:string,balance_before:string,balance_after:string} */
    private function effect(string $accountId, BigInteger $before, BigInteger $after): array
    {
        return ['account_id' => $accountId, 'signed_amount' => (string) $after->minus($before),
            'balance_before' => (string) $before, 'balance_after' => (string) $after];
    }
}
