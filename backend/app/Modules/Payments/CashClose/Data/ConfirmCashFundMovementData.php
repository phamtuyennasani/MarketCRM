<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Data;

use App\Modules\Payments\Refunds\Data\RefundInput;

final readonly class ConfirmCashFundMovementData
{
    /** @param array{schema:int,movement_id:string,expected_version:int,expected_shift_id:string,actual_amount:string,remainder_not_delivered:bool,reason:string} $values */
    private function __construct(public array $values) {}

    /** @param array<string,mixed> $input */
    public static function from(array $input): self
    {
        $v = RefundInput::fields($input, ['schema', 'movement_id', 'expected_version', 'expected_shift_id', 'actual_amount', 'remainder_not_delivered', 'reason']);
        RefundInput::check($v['schema'] === 1 && is_bool($v['remainder_not_delivered']));
        RefundInput::uuid($v['movement_id']);
        RefundInput::uuid($v['expected_shift_id']);
        RefundInput::version($v['expected_version']);
        RefundInput::money($v['actual_amount']);
        RefundInput::check($v['actual_amount'] !== '0');

        return new self(['schema' => 1, 'movement_id' => $v['movement_id'], 'expected_version' => $v['expected_version'],
            'expected_shift_id' => $v['expected_shift_id'], 'actual_amount' => $v['actual_amount'],
            'remainder_not_delivered' => $v['remainder_not_delivered'], 'reason' => RefundInput::text($v['reason'])]);
    }

    /** @return array<string,mixed> */
    public function payload(): array
    {
        return $this->values;
    }
}
