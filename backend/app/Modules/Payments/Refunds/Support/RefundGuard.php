<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Support;

use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use Brick\Math\BigInteger;
use DateTimeImmutable;
use DateTimeZone;

final class RefundGuard
{
    /** @phpstan-assert true $valid */
    public static function check(bool $valid, string $code = 'REFUND_SOURCE_INCONSISTENT'): void
    {
        if (! $valid) {
            throw new DomainError($code, 'Chứng từ hoàn tiền hoặc lịch sử liên kết không khớp. Cần đối soát trước khi ghi tiếp.');
        }
    }

    /** @phpstan-assert-if-true string $value */
    public static function uuid(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/D', $value) === 1;
    }

    public static function money(mixed $value): BigInteger
    {
        self::check(is_string($value) && preg_match('/\A(?:0|[1-9][0-9]{0,19})\z/D', $value) === 1);

        return BigInteger::of($value);
    }

    public static function version(mixed $value): int
    {
        self::check(is_int($value) && $value > 0 && $value <= 4294967295);

        return $value;
    }

    public static function sequence(mixed $value): BigInteger
    {
        $sequence = self::money($value);
        self::check($sequence->isLessThanOrEqualTo('18446744073709551615'));

        return $sequence;
    }

    public static function utc(mixed $value): string
    {
        self::check(is_string($value), 'REFUND_SOURCE_TIME');
        $time = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s.u', $value, new DateTimeZone('UTC'));
        self::check($time !== false && $time->format('Y-m-d H:i:s.u') === $value, 'REFUND_SOURCE_TIME');

        return $value;
    }

    /** @param array<array-key,mixed> $left
     * @param  array<array-key,mixed>  $right
     */
    public static function same(array $left, array $right): bool
    {
        $canonical = new CanonicalPayload;

        return $canonical->hash($left) === $canonical->hash($right);
    }

    /** @param array<array-key,array<string,mixed>> $rows
     * @return array<string,array<string,mixed>>
     */
    public static function indexed(array $rows): array
    {
        $result = [];
        foreach ($rows as $row) {
            $id = $row['id'] ?? null;
            self::check(self::uuid($id) && ! isset($result[$id]), 'REFUND_GRAPH_IDENTITY');
            $result[$id] = $row;
        }

        return $result;
    }
}
