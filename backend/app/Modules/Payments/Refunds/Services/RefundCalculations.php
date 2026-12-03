<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Services;

use App\Modules\Payments\Refunds\Math\CalculateRefundPayout;
use App\Modules\Payments\Refunds\Math\CalculateReturnResolution;
use App\Modules\Payments\Refunds\Math\RefundError;
use App\Modules\Payments\Refunds\Math\RefundPayoutData;
use App\Modules\Payments\Refunds\Math\ReturnResolutionData;
use App\Support\Errors\DomainError;

/** Translate pure calculator failures into the application's stable domain response. */
final class RefundCalculations
{
    public function __construct(private CalculateReturnResolution $returns, private CalculateRefundPayout $payouts) {}

    /** @param array<string,mixed> $facts
     * @return array<string,mixed>
     */
    public function resolution(array $facts): array
    {
        try {
            return $this->returns->calculate(ReturnResolutionData::from($facts));
        } catch (RefundError $error) {
            throw $this->failure($error);
        }
    }

    /** @param array<string,mixed> $facts
     * @param  array<string,mixed>  $command
     * @return array<string,mixed>
     */
    public function payout(array $facts, array $command): array
    {
        try {
            return $this->payouts->transition(RefundPayoutData::from($facts), $command);
        } catch (RefundError $error) {
            throw $this->failure($error);
        }
    }

    private function failure(RefundError $error): DomainError
    {
        return new DomainError($error->errorCode, 'Nội dung hoàn tiền không khớp căn cứ, hạn mức hoặc trạng thái hiện tại. Giữ nội dung và kiểm tra lại.',
            $error->httpStatus, $error->field === '' ? [] : ['field' => $error->field]);
    }
}
