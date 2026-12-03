<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Data;

final readonly class PayoutCancellationData
{
    /** @param array<string,mixed> $values */
    private function __construct(public array $values) {}

    /** @param array<string,mixed> $input */
    public static function from(array $input): self
    {
        $input = RefundInput::fields($input, ['schema', 'payout_intent_id', 'expected_version', 'confirmed_not_delivered', 'reason']);
        RefundInput::check($input['schema'] === 1 && $input['confirmed_not_delivered'] === true);
        RefundInput::uuid($input['payout_intent_id']);
        RefundInput::version($input['expected_version']);
        $input['reason'] = RefundInput::text($input['reason']);

        return new self($input);
    }

    /** @return array<string,mixed> */
    public function payload(): array
    {
        return $this->values;
    }
}
