<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Math;

use Brick\Math\BigInteger;

final class RefundNumbers
{
    public const string MAX_MONEY = '99999999999999999999';

    public const int MAX_VERSION = 4294967295;

    public const string MAX_SEQUENCE = '18446744073709551615';

    public static function money(mixed $value, string $field): BigInteger
    {
        if (! is_string($value) || preg_match('/\A(?:0|[1-9][0-9]{0,19})\z/D', $value) !== 1) {
            throw new RefundError('REFUND_DATA_INVALID', 422, $field);
        }

        return BigInteger::of($value);
    }

    public static function sequence(mixed $value, string $field): BigInteger
    {
        $result = self::money($value, $field);
        if ($result->isGreaterThan(self::MAX_SEQUENCE)) {
            throw new RefundError('REFUND_DATA_INVALID', 422, $field);
        }

        return $result;
    }

    public static function version(mixed $value, string $field): int
    {
        if (! is_int($value) || $value < 1 || $value > self::MAX_VERSION) {
            throw new RefundError('REFUND_DATA_INVALID', 422, $field);
        }

        return $value;
    }

    public static function id(mixed $value, string $field): string
    {
        if (! is_string($value) || preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/D', $value) !== 1) {
            throw new RefundError('REFUND_DATA_INVALID', 422, $field);
        }

        return $value;
    }

    public static function text(mixed $value, string $field): string
    {
        if (! is_string($value) || trim($value) === '' || strlen($value) > 4000 || str_contains($value, "\0")) {
            throw new RefundError('RETURN_EVIDENCE_REQUIRED', 422, $field);
        }

        return $value;
    }

    /** @param list<string> $fields
     * @return array<string,mixed>
     */
    public static function shape(mixed $value, array $fields, string $field): array
    {
        if (! is_array($value) || array_diff(array_keys($value), $fields) !== [] || array_diff($fields, array_keys($value)) !== []) {
            throw new RefundError('REFUND_DATA_INVALID', 422, $field);
        }

        return $value;
    }

    /** @param list<string> $allowed */
    public static function enum(mixed $value, array $allowed, string $field): string
    {
        if (! is_string($value) || ! in_array($value, $allowed, true)) {
            throw new RefundError('REFUND_DATA_INVALID', 422, $field);
        }

        return $value;
    }

    public static function capacity(int $version, int $increments, string $field): void
    {
        if ($increments < 0 || BigInteger::of($version)->plus($increments)->isGreaterThan(self::MAX_VERSION)) {
            throw new RefundError('PAYMENT_LIMIT_EXCEEDED', 422, $field);
        }
    }

    public static function sequenceCapacity(BigInteger $sequence, int $increments, string $field = 'cash.sequence'): void
    {
        if ($sequence->plus($increments)->isGreaterThan(self::MAX_SEQUENCE)) {
            throw new RefundError('PAYMENT_LIMIT_EXCEEDED', 422, $field);
        }
    }
}
