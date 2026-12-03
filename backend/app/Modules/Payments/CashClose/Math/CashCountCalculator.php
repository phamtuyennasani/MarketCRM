<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Math;

use App\Modules\Payments\CashClose\Data\CashCountData;
use Brick\Math\BigInteger;

final class CashCountCalculator
{
    /** No balancing cash/debt entry is produced; the writer must enforce both variance requirements.
     * @return array{expected_amount:string,counted_amount:string,difference_amount:string,requires_variance_reason:bool,requires_variance_approval:bool,cash_delta:string,debt_delta:string}
     */
    public function calculate(CashCountData $data): array
    {
        $v = $data->values;
        $expected = BigInteger::of($v['opening_amount'])->plus($v['retained_receipts_amount'])->plus($v['funding_amount'])
            ->minus($v['actual_payout_amount'])->minus($v['actual_remittance_amount'])->plus($v['applied_same_origin_correction_delta']);
        if ($expected->isNegative()) {
            throw new CalculationError('EXPECTED_CASH_NEGATIVE', 'expected_amount');
        }
        $storedExpected = ExactMoney::result($expected, 'expected_amount');
        $difference = BigInteger::of($v['counted_amount'])->minus($expected);
        $variance = ! $difference->isZero();

        return ['expected_amount' => $storedExpected, 'counted_amount' => $v['counted_amount'],
            'difference_amount' => ExactMoney::result($difference, 'difference_amount'),
            'requires_variance_reason' => $variance, 'requires_variance_approval' => $variance,
            'cash_delta' => '0', 'debt_delta' => '0'];
    }
}
