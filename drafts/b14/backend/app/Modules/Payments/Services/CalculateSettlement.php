<?php

declare(strict_types=1);

namespace App\Modules\Payments\Services;

use App\Support\Decimal\Money;
use App\Support\Errors\DomainError;
use InvalidArgumentException;

final class CalculateSettlement
{
    public function checkout(string $saleKind, string $debt, string $saleTotal, string $tendered): SettlementPlan
    {
        if (! in_array($saleKind, ['RETAIL', 'WHOLESALE'], true)) {
            throw new InvalidArgumentException('Unknown sale kind.');
        }
        $before = $this->nonnegative($debt);
        $total = $this->nonnegative($saleTotal);
        $cash = $this->nonnegative($tendered);
        $zero = Money::of('0');
        if ($saleKind === 'RETAIL') {
            if (! $before->isZero()) {
                throw new InvalidArgumentException('Retail checkout has no receivable account.');
            }
            if ($cash->compareTo($total) < 0) {
                throw new DomainError('RETAIL_PAYMENT_INSUFFICIENT', 'Khách lẻ cần thanh toán đủ tiền đơn hàng.', 422,
                    ['field' => 'amount_tendered']);
            }
            $paid = $total;
            $credit = $collected = $after = $zero;
            $change = $cash->minus($total);
        } else {
            $paid = $cash->compareTo($total) < 0 ? $cash : $total;
            $credit = $total->minus($paid);
            $rest = $cash->minus($paid);
            $collected = $rest->compareTo($before) < 0 ? $rest : $before;
            $change = $rest->minus($collected);
            // Do not form D+S: a fully paid sale must not overflow an unchanged D.
            $after = $credit->isPositive() ? $before->plus($credit) : $before->minus($collected);
        }
        $status = $credit->isZero() ? 'PAID' : ($paid->isZero() ? 'UNPAID' : 'PARTIALLY_PAID');

        return new SettlementPlan('CHECKOUT', $saleKind, $total->toString(), $cash->toString(), $paid->toString(),
            $credit->toString(), $collected->toString(), $change->toString(), $paid->plus($collected)->toString(),
            $before->toString(), $after->toString(), $status);
    }

    public function collection(string $debt, string $tendered): SettlementPlan
    {
        $before = $this->nonnegative($debt);
        $cash = $this->nonnegative($tendered);
        $collected = $cash->compareTo($before) < 0 ? $cash : $before;

        return new SettlementPlan('DEBT_COLLECTION', null, null, $cash->toString(), '0', '0', $collected->toString(),
            $cash->minus($collected)->toString(), $collected->toString(), $before->toString(),
            $before->minus($collected)->toString(), null);
    }

    private function nonnegative(string $input): Money
    {
        $value = Money::of($input);
        if ($value->isNegative()) {
            throw new InvalidArgumentException('Settlement amounts must not be negative.');
        }

        return $value;
    }
}
