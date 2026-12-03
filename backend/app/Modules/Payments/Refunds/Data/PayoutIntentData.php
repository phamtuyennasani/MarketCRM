<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Data;

final readonly class PayoutIntentData
{
    /** @param array<string,mixed> $values */
    private function __construct(public array $values) {}

    /** @param array<string,mixed> $input */
    public static function from(array $input): self
    {
        $input = RefundInput::fields($input, ['schema', 'obligation_id', 'expected_version', 'expected_shift_id',
            'amount', 'method', 'delivery_reference']);
        RefundInput::check($input['schema'] === 1 && $input['method'] === 'CASH');
        RefundInput::uuid($input['obligation_id']);
        RefundInput::uuid($input['expected_shift_id']);
        RefundInput::version($input['expected_version']);
        RefundInput::money($input['amount']);
        RefundInput::check($input['amount'] !== '0');
        $input['delivery_reference'] = RefundInput::text($input['delivery_reference'], 191);

        return new self($input);
    }

    /** @return array<string,mixed> */
    public function payload(): array
    {
        return $this->values;
    }
}
