<?php

declare(strict_types=1);

namespace App\Modules\Payments\Services;

use App\Modules\Sales\Data\SaleData;
use App\Support\Errors\DomainError;
use LogicException;
use OverflowException;

final class PrepareSettlement
{
    public function __construct(private CalculateSettlement $calculator) {}

    public function checkout(PaymentContext $context, SaleData $data, string $saleTotal): SettlementPlan
    {
        if ($data->amountTendered === null) {
            throw new LogicException('Money checkout context requires normalized amount tendered.');
        }
        try {
            $plan = $this->calculator->checkout($data->saleKind, $context->debtBefore, $saleTotal, $data->amountTendered);
        } catch (OverflowException) {
            throw $this->overflow();
        }
        $context->assertLimits($plan);

        return $plan;
    }

    public function collection(PaymentContext $context, string $tendered): SettlementPlan
    {
        try {
            $plan = $this->calculator->collection($context->debtBefore, $tendered);
        } catch (OverflowException) {
            throw $this->overflow();
        }
        $context->assertLimits($plan);

        return $plan;
    }

    private function overflow(): DomainError
    {
        return new DomainError('PAYMENT_LIMIT_EXCEEDED', 'Số tiền sau giao dịch vượt giới hạn lưu; chưa ghi giao dịch.', 422,
            ['field' => 'amount_tendered']);
    }
}
