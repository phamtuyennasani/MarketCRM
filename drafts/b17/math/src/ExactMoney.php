<?php

declare(strict_types=1);

namespace DraftB17;

use App\Support\Decimal\Money;
use Brick\Math\BigInteger;
use OverflowException;

final class ExactMoney
{
    public static function input(mixed $value, string $field, bool $signed = false): string
    {
        $pattern = $signed ? '/\A(?:0|-?[1-9][0-9]*)\z/D' : '/\A(?:0|[1-9][0-9]*)\z/D';
        if (! is_string($value) || preg_match($pattern, $value) !== 1) {
            throw new CalculationError('INVALID_MONEY', $field);
        }
        try {
            return Money::of($value)->toString();
        } catch (OverflowException) {
            throw new CalculationError('MONEY_LIMIT', $field);
        }
    }

    public static function result(BigInteger $value, string $field): string
    {
        return self::input((string) $value, $field, true);
    }

    /**
     * @param  array<string,mixed>  $input
     * @param  list<string>  $fields
     */
    public static function fields(array $input, array $fields): void
    {
        foreach (array_keys($input) as $field) {
            if (! in_array($field, $fields, true)) {
                throw new CalculationError('UNKNOWN_FIELD', (string) $field);
            }
        }
        foreach ($fields as $field) {
            if (! array_key_exists($field, $input)) {
                throw new CalculationError('MISSING_FIELD', $field);
            }
        }
    }
}
