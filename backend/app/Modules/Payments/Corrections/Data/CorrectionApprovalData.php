<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Data;

use App\Modules\Payments\Corrections\Support\CorrectionGuard as Guard;
use App\Support\Errors\DomainError;

final readonly class CorrectionApprovalData
{
    /**
     * @param  array<string,mixed>  $values
     */
    private function __construct(public array $values, public ?string $previewToken) {}

    /**
     * @param  array<string,mixed>  $input
     */
    public static function from(array $input): self
    {
        $keys = ['schema', 'correction_id', 'expected_version', 'expected_source_version', 'expected_shift_id'];
        $token = $input['preview_token'] ?? null;
        unset($input['preview_token']);
        if (array_diff(array_keys($input), $keys) !== [] || array_diff($keys, array_keys($input)) !== []
            || ($input['schema'] ?? null) !== 1 || ! Guard::uuid($input['correction_id'] ?? null) || ! Guard::uuid($input['expected_shift_id'] ?? null)
            || ! is_int($input['expected_version'] ?? null) || $input['expected_version'] < 1 || $input['expected_version'] > 4294967295
            || ! is_int($input['expected_source_version'] ?? null) || $input['expected_source_version'] < 1 || $input['expected_source_version'] > 4294967295
            || ($token !== null && (! is_string($token) || $token === '' || strlen($token) > 16384))) {
            throw new DomainError('CORRECTION_INPUT_INVALID', 'Dữ liệu duyệt sửa không đúng định dạng.', 422);
        }

        return new self($input, $token);
    }

    /**
     * @return array<string,mixed>
     */
    public function payload(): array
    {
        return $this->values;
    }
}
