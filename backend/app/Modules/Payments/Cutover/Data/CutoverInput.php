<?php

declare(strict_types=1);

namespace App\Modules\Payments\Cutover\Data;

use App\Support\Errors\DomainError;
use DateTimeImmutable;
use DateTimeZone;

final class CutoverInput
{
    /** @param array<string,mixed> $input
     * @param list<string> $required
     * @param array<string,mixed> $defaults
     * @return array<string,mixed> */
    public static function fields(array $input, array $required, array $defaults = []): array
    {
        self::check(array_diff(array_keys($input), [...$required, ...array_keys($defaults)]) === [] && array_diff($required, array_keys($input)) === []);

        return $input + $defaults;
    }

    public static function uuid(mixed $value): string
    {
        self::check(is_string($value) && preg_match('/\A[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}\z/D', $value) === 1);

        return strtolower($value);
    }

    public static function version(mixed $value): int
    {
        self::check(is_int($value) && $value > 0 && $value < 4294967295);

        return $value;
    }

    public static function text(mixed $value, int $max = 4000): string
    {
        self::check(is_string($value) && mb_check_encoding($value, 'UTF-8') && trim($value) !== '' && strlen($value) <= $max && ! str_contains($value, "\0"));

        return trim($value);
    }

    public static function fingerprint(mixed $value): string
    {
        self::check(is_string($value) && preg_match('/\A[0-9a-f]{64}\z/D', $value) === 1);

        return $value;
    }

    public static function timestamp(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        self::check(is_string($value) && preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})\z/D', $value) === 1);
        try {
            $date = new DateTimeImmutable($value);
        } catch (\Exception) {
            throw new DomainError('CUTOVER_INPUT_INVALID', 'Mốc thời gian chuyển sổ không hợp lệ.', 422);
        }
        self::check(DateTimeImmutable::getLastErrors() === false);

        return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
    }

    public static function check(bool $condition): void
    {
        if (! $condition) {
            throw new DomainError('CUTOVER_INPUT_INVALID', 'Dữ liệu chuyển sổ không đúng định dạng hoặc chứa trường không được hỗ trợ.', 422);
        }
    }
}
