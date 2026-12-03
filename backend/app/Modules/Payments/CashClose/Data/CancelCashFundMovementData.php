<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Data;

use App\Modules\Payments\Refunds\Data\RefundInput;

final readonly class CancelCashFundMovementData
{
    /** @param array{schema:int,movement_id:string,expected_version:int,confirmed_not_delivered:bool,reason:string} $values */
    private function __construct(public array $values) {}

    /** @param array<string,mixed> $input */
    public static function from(array $input): self
    {
        $v = RefundInput::fields($input, ['schema', 'movement_id', 'expected_version', 'confirmed_not_delivered', 'reason']);
        RefundInput::check($v['schema'] === 1 && $v['confirmed_not_delivered'] === true);
        RefundInput::uuid($v['movement_id']);
        RefundInput::version($v['expected_version']);

        return new self(['schema' => 1, 'movement_id' => $v['movement_id'], 'expected_version' => $v['expected_version'],
            'confirmed_not_delivered' => true, 'reason' => RefundInput::text($v['reason'])]);
    }

    /** @return array<string,mixed> */
    public function payload(): array
    {
        return $this->values;
    }
}
