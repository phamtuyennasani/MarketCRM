<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Data;

use App\Support\Errors\DomainError;

/** Strict public transport, never a source of authoritative money or balance facts. */
final class RefundInput
{
    /** @param array<string,mixed> $input
     * @param  list<string>  $required
     * @param  array<string,mixed>  $defaults
     * @return array<string,mixed>
     */
    public static function fields(array $input, array $required, array $defaults = []): array
    {
        self::check(array_diff(array_keys($input), [...$required, ...array_keys($defaults)]) === []
            && array_diff($required, array_keys($input)) === []);

        return $input + $defaults;
    }

    public static function uuid(mixed $value, bool $nullable = false): void
    {
        self::check(($nullable && $value === null) || (is_string($value)
            && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/D', $value) === 1));
    }

    public static function version(mixed $value, bool $nullable = false): void
    {
        self::check(($nullable && $value === null) || (is_int($value) && $value >= 1 && $value <= 4294967295));
    }

    public static function money(mixed $value, bool $nullable = false): void
    {
        self::check(($nullable && $value === null) || (is_string($value) && preg_match('/\A(?:0|[1-9][0-9]{0,19})\z/D', $value) === 1));
    }

    public static function text(mixed $value, int $limit = 2000, bool $nullable = false): ?string
    {
        if ($nullable && $value === null) {
            return null;
        }
        if (! is_string($value) || trim($value) === '' || ! mb_check_encoding($value, 'UTF-8')
            || mb_strlen($value) > $limit || strlen($value) > 4000 || str_contains($value, "\0")) {
            self::invalid();
        }

        return trim($value);
    }

    /** @return list<string> */
    public static function receiptEvidence(mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value) || count($value) > 20) {
            self::invalid();
        }
        $ids = [];
        foreach ($value as $id) {
            if (! is_string($id)) {
                self::invalid();
            }
            self::uuid($id);
            $ids[] = $id;
        }
        self::check(count(array_unique($ids)) === count($ids));
        sort($ids, SORT_STRING);

        return $ids;
    }

    public static function check(bool $condition): void
    {
        if (! $condition) {
            self::invalid();
        }
    }

    private static function invalid(): never
    {
        throw new DomainError('REFUND_INPUT_INVALID', 'Dữ liệu xử lý trả hoặc hoàn không đúng định dạng hay chứa trường không được hỗ trợ.', 422);
    }
}
