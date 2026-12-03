<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Math;

use Brick\Math\BigInteger;

/** Plans counters only. Cash correction changes projection/version, NOT cash-event sequence. */
final class PostingLimits
{
    public const int MAX_VERSION = 4294967295;

    public const string MAX_SEQUENCE = '18446744073709551615';

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function check(CorrectionPlan $plan, array $input): array
    {
        $fields = ['source_version', 'correction_version', 'apply_cash_projection', 'cash_balance', 'cash_version', 'cash_sequence', 'accounts'];
        if (array_diff(array_keys($input), $fields) !== [] || array_diff($fields, array_keys($input)) !== []
            || ! is_bool($input['apply_cash_projection']) || ! is_array($input['accounts'])) {
            throw new CorrectionError('CORRECTION_DATA_INVALID', 422, 'limits');
        }
        $sourceVersion = $this->version($input['source_version'], 'source_version');
        $requestVersion = $this->version($input['correction_version'], 'correction_version');
        $this->headroom($sourceVersion, 'source_version');
        $this->headroom($requestVersion, 'correction_version');
        $cashVersion = $this->version($input['cash_version'], 'cash_version');
        $cashSequence = $this->sequence($input['cash_sequence'], 'cash_sequence');
        $cash = CorrectionData::money($input['cash_balance'], 'cash_balance');
        $delta = BigInteger::of($plan->values['cash_delta']);
        if ($input['apply_cash_projection'] && ! $delta->isZero()) {
            $this->headroom($cashVersion, 'cash_version');
            $cash = $cash->plus($delta);
            if ($cash->isNegative() || $cash->isGreaterThan(CalculateCorrection::MAX_MONEY)) {
                throw new CorrectionError('PAYMENT_LIMIT_EXCEEDED', 422, 'cash_balance');
            }
            $cashVersion++;
        }
        $effects = $plan->accountEffects();
        $accountIds = $plan->observedAccountIds;
        if (array_diff(array_keys($input['accounts']), $accountIds) !== [] || array_diff($accountIds, array_keys($input['accounts'])) !== []) {
            throw new CorrectionError('CORRECTION_DATA_INVALID', 422, 'accounts');
        }
        $accounts = [];
        $effectIds = array_column($effects, 'account_id');
        foreach ($accountIds as $id) {
            $facts = $input['accounts'][$id];
            if (! is_array($facts) || count($facts) !== 2 || array_diff(array_keys($facts), ['version', 'sequence']) !== []) {
                throw new CorrectionError('CORRECTION_DATA_INVALID', 422, 'accounts');
            }
            $version = $this->version($facts['version'], 'account_version');
            $sequence = $this->sequence($facts['sequence'], 'account_sequence');
            $changed = in_array($id, $effectIds, true);
            if ($changed) {
                $this->headroom($version, 'account_version');
            }
            if ($changed && $sequence->isEqualTo(self::MAX_SEQUENCE)) {
                throw new CorrectionError('PAYMENT_LIMIT_EXCEEDED', 422, 'account_sequence');
            }
            $accounts[$id] = ['version_after' => $version + ($changed ? 1 : 0), 'sequence_after' => (string) $sequence->plus($changed ? 1 : 0)];
        }

        return ['source_version_after' => $sourceVersion + 1, 'correction_version_after' => $requestVersion + 1,
            'cash_balance_after' => (string) $cash, 'cash_version_after' => $cashVersion, 'cash_sequence_after' => (string) $cashSequence,
            'accounts' => $accounts];
    }

    private function version(mixed $value, string $field): int
    {
        if (! is_int($value) || $value < 1 || $value > self::MAX_VERSION) {
            throw new CorrectionError('CORRECTION_DATA_INVALID', 422, $field);
        }

        return $value;
    }

    private function sequence(mixed $value, string $field): BigInteger
    {
        $value = CorrectionData::money($value, $field);
        if ($value->isGreaterThan(self::MAX_SEQUENCE)) {
            throw new CorrectionError('CORRECTION_DATA_INVALID', 422, $field);
        }

        return $value;
    }

    private function headroom(int $value, string $field): void
    {
        if ($value === self::MAX_VERSION) {
            throw new CorrectionError('PAYMENT_LIMIT_EXCEEDED', 422, $field);
        }
    }
}
