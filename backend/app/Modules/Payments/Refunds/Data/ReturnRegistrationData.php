<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Data;

final readonly class ReturnRegistrationData
{
    /** @param array<string,mixed> $values */
    private function __construct(public array $values) {}

    /** @param array<string,mixed> $input */
    public static function from(array $input): self
    {
        $input = RefundInput::fields($input, ['schema', 'source_kind', 'source_id', 'expected_source_version',
            'expected_source_fingerprint', 'expected_shift_id', 'reason']);
        RefundInput::check($input['schema'] === 1 && in_array($input['source_kind'], ['RETURN', 'VOID'], true)
            && is_string($input['expected_source_fingerprint'])
            && preg_match('/\A[0-9a-f]{64}\z/D', $input['expected_source_fingerprint']) === 1);
        RefundInput::uuid($input['source_id']);
        RefundInput::uuid($input['expected_shift_id']);
        RefundInput::version($input['expected_source_version']);
        $input['reason'] = RefundInput::text($input['reason']);

        return new self($input);
    }

    /** @return array<string,mixed> */
    public function payload(): array
    {
        return $this->values;
    }
}
