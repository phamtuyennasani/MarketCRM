<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Data;

use App\Modules\Payments\Refunds\Data\RefundInput;

final readonly class CreateCashFundMovementData
{
    /** @param array{schema:int,site_id:string,cash_session_id:string,expected_shift_id:string,expected_cash_version:int,recipient_id:string,amount:string,reason:string} $values */
    private function __construct(public array $values) {}

    /** @param array<string,mixed> $input */
    public static function from(array $input): self
    {
        $v = RefundInput::fields($input, ['schema', 'site_id', 'cash_session_id', 'expected_shift_id', 'expected_cash_version', 'recipient_id', 'amount', 'reason']);
        RefundInput::check($v['schema'] === 1);
        foreach (['site_id', 'cash_session_id', 'expected_shift_id', 'recipient_id'] as $field) {
            RefundInput::uuid($v[$field]);
        }
        RefundInput::version($v['expected_cash_version']);
        RefundInput::money($v['amount']);
        RefundInput::check($v['amount'] !== '0');

        return new self(['schema' => 1, 'site_id' => $v['site_id'], 'cash_session_id' => $v['cash_session_id'],
            'expected_shift_id' => $v['expected_shift_id'], 'expected_cash_version' => $v['expected_cash_version'],
            'recipient_id' => $v['recipient_id'], 'amount' => $v['amount'], 'reason' => RefundInput::text($v['reason'])]);
    }

    /** @return array<string,mixed> */
    public function payload(): array
    {
        return $this->values;
    }
}
