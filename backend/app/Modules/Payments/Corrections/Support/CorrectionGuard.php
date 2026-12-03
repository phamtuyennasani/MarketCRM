<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Support;

use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use Brick\Math\BigInteger;

final class CorrectionGuard
{
    /** @phpstan-assert true $valid */
    public static function check(bool $valid, string $code): void
    {
        if (! $valid) {
            throw new DomainError($code, 'Nguồn sửa phiếu không còn khớp phiên bản, phạm vi hoặc chứng từ liên quan.');
        }
    }

    public static function uuid(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/D', $value) === 1;
    }

    public static function money(mixed $value, bool $signed = false): BigInteger
    {
        self::check(is_string($value) && $value !== '-0'
            && preg_match($signed ? '/\A-?(?:0|[1-9][0-9]{0,19})\z/D' : '/\A(?:0|[1-9][0-9]{0,19})\z/D', $value) === 1,
            'CORRECTION_MONEY_INVALID');

        return BigInteger::of($value);
    }

    public static function version(mixed $value): int
    {
        self::check(is_int($value) && $value >= 1 && $value <= 4294967295, 'CORRECTION_VERSION_INVALID');

        return $value;
    }

    /**
     * @param  array<array-key,mixed>  $a
     * @param  array<array-key,mixed>  $b
     */
    public static function same(array $a, array $b): bool
    {
        return (new CanonicalPayload)->hash($a) === (new CanonicalPayload)->hash($b);
    }

    /**
     * @param  array<array-key,mixed>  $rows
     * @return array<string,array<string,mixed>>
     */
    public static function indexed(array $rows): array
    {
        $result = [];
        foreach ($rows as $row) {
            self::check(is_array($row) && self::uuid($row['id'] ?? null) && ! isset($result[$row['id']]), 'CORRECTION_DUPLICATE_ID');
            $result[$row['id']] = $row;
        }

        return $result;
    }
}
