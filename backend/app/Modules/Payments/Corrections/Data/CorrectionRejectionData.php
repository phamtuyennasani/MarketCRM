<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Data;

use App\Modules\Payments\Corrections\Support\CorrectionGuard as Guard;
use App\Support\Errors\DomainError;

final readonly class CorrectionRejectionData
{
    /** @param array{schema:int,correction_id:string,expected_version:int,reason:string} $values */
    private function __construct(public array $values) {}

    /** @param array<string,mixed> $input */
    public static function from(array $input): self
    {
        $keys = ['schema', 'correction_id', 'expected_version', 'reason'];
        if (array_diff(array_keys($input), $keys) !== [] || array_diff($keys, array_keys($input)) !== []
            || ($input['schema'] ?? null) !== 1 || ! is_string($input['correction_id'] ?? null) || ! Guard::uuid($input['correction_id'])
            || ! is_int($input['expected_version'] ?? null) || $input['expected_version'] < 1 || $input['expected_version'] > 4294967295
            || ! is_string($input['reason'] ?? null) || trim($input['reason']) === '' || mb_strlen($input['reason']) > 2000) {
            throw new DomainError('CORRECTION_INPUT_INVALID', 'Từ chối yêu cầu cần đúng phiên bản và lý do rõ ràng.', 422);
        }

        return new self(['schema' => 1, 'correction_id' => $input['correction_id'],
            'expected_version' => $input['expected_version'], 'reason' => trim($input['reason'])]);
    }

    /** @return array{schema:int,correction_id:string,expected_version:int,reason:string} */
    public function payload(): array
    {
        return $this->values;
    }
}
