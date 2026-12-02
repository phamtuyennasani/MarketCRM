<?php

declare(strict_types=1);

namespace App\Support\Decimal;

use Brick\Math\BigDecimal;
use InvalidArgumentException;
use JsonSerializable;
use OverflowException;
use Stringable;

/**
 * Exact, signed database decimal. Positive-only business rules belong to actions.
 */
abstract readonly class DecimalValue implements JsonSerializable, Stringable
{
    protected const int PRECISION = 0;

    protected const int SCALE = 0;

    final protected function __construct(protected BigDecimal $value) {}

    final public static function of(mixed $input): static
    {
        if (! is_string($input) || ! preg_match('/^-?\d+(?:\.(\d+))?$/D', $input, $matches)) {
            throw new InvalidArgumentException('Decimal input must be an ordinary decimal string.');
        }

        if (strlen($matches[1] ?? '') > static::SCALE) {
            throw new InvalidArgumentException('Decimal input exceeds the allowed fractional precision.');
        }

        $integerPart = ltrim(explode('.', ltrim($input, '-'), 2)[0], '0');
        if (strlen($integerPart) > static::PRECISION - static::SCALE) {
            throw new OverflowException('Decimal input exceeds the database range.');
        }

        return static::fromExactDecimal(BigDecimal::of($input));
    }

    final protected static function fromExactDecimal(BigDecimal $value): static
    {
        $scaled = $value->toScale(static::SCALE);
        $limit = BigDecimal::of('1'.str_repeat('0', static::PRECISION - static::SCALE));
        if ($scaled->abs()->isGreaterThanOrEqualTo($limit)) {
            throw new OverflowException('Decimal result exceeds the database range.');
        }

        return new static($scaled);
    }

    final public function plus(self $other): static
    {
        $this->assertSameType($other);

        return static::fromExactDecimal($this->value->plus($other->value));
    }

    final public function minus(self $other): static
    {
        $this->assertSameType($other);

        return static::fromExactDecimal($this->value->minus($other->value));
    }

    final public function negated(): static
    {
        return static::fromExactDecimal($this->value->negated());
    }

    final public function compareTo(self $other): int
    {
        $this->assertSameType($other);

        return $this->value->compareTo($other->value);
    }

    final public function isZero(): bool
    {
        return $this->value->isZero();
    }

    final public function isPositive(): bool
    {
        return $this->value->isPositive();
    }

    final public function isNegative(): bool
    {
        return $this->value->isNegative();
    }

    final public function toBigDecimal(): BigDecimal
    {
        return $this->value;
    }

    final public function toString(): string
    {
        return (string) $this->value;
    }

    final public function __toString(): string
    {
        return $this->toString();
    }

    final public function jsonSerialize(): string
    {
        return $this->toString();
    }

    private function assertSameType(self $other): void
    {
        if ($other::class !== static::class) {
            throw new InvalidArgumentException('Cannot combine different decimal units.');
        }
    }
}
