<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Data;

final readonly class PayoutConfirmationData
{
    /** @param array<string,mixed> $values */
    private function __construct(public array $values) {}

    /** @param array<string,mixed> $input */
    public static function from(array $input): self
    {
        $input = RefundInput::fields($input, ['schema', 'obligation_id', 'payout_intent_id', 'expected_version',
            'amount', 'method', 'delivery_reference', 'confirmed_delivered', 'remainder_not_delivered'], ['remainder_reason' => null]);
        RefundInput::check($input['schema'] === 1 && $input['method'] === 'CASH' && $input['confirmed_delivered'] === true
            && is_bool($input['remainder_not_delivered']));
        foreach (['obligation_id', 'payout_intent_id'] as $field) {
            RefundInput::uuid($input[$field]);
        }
        RefundInput::version($input['expected_version']);
        RefundInput::money($input['amount']);
        RefundInput::check($input['amount'] !== '0');
        $input['delivery_reference'] = RefundInput::text($input['delivery_reference'], 191);
        $input['remainder_reason'] = RefundInput::text($input['remainder_reason'], nullable: true);
        RefundInput::check($input['remainder_not_delivered'] ? $input['remainder_reason'] !== null : $input['remainder_reason'] === null);

        return new self($input);
    }

    /** @return array<string,mixed> */
    public function payload(): array
    {
        return $this->values;
    }
}
