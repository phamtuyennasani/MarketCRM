<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Math;

use Brick\Math\BigInteger;
use LogicException;

/** Trusted server facts plus normalized requested facts; NOT a public HTTP source/account DTO. */
final readonly class CorrectionData
{
    /** @param array<string,string|null> $facts */
    private function __construct(public string $kind, public array $facts) {}

    /** @param array<string,mixed> $input */
    public static function from(array $input): self
    {
        $kind = $input['kind'] ?? null;
        $fields = match ($kind) {
            'CUSTOMER' => ['amount', 'available_amount', 'wrong_debt', 'correct_debt', 'wrong_account_id', 'correct_account_id'],
            'STANDALONE_AMOUNT' => ['debt', 'prior_debt_collection', 'prior_retained', 'amount_tendered', 'historical_change', 'existing_refund', 'account_id'],
            'CHECKOUT_AMOUNT' => ['sale_kind', 'total', 'prior_paid', 'prior_credit', 'prior_debt_collection', 'prior_retained',
                'debt', 'amount_tendered', 'historical_change', 'existing_refund', 'account_id'],
            default => throw new CorrectionError('CORRECTION_DATA_INVALID', 422, 'kind'),
        };
        if (array_diff(array_keys($input), ['kind', ...$fields]) !== [] || array_diff($fields, array_keys($input)) !== []) {
            throw new CorrectionError('CORRECTION_DATA_INVALID', 422, 'input');
        }
        $facts = [];
        foreach ($fields as $field) {
            $value = $input[$field];
            if ($field === 'sale_kind') {
                if (! in_array($value, ['RETAIL', 'WHOLESALE'], true)) {
                    throw new CorrectionError('CORRECTION_DATA_INVALID', 422, $field);
                }
            } elseif (str_ends_with($field, 'account_id')) {
                if (! ($kind === 'CHECKOUT_AMOUNT' && $input['sale_kind'] === 'RETAIL' && $value === null)
                    && (! is_string($value) || preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/D', $value) !== 1)) {
                    throw new CorrectionError('CORRECTION_DATA_INVALID', 422, $field);
                }
            } else {
                self::money($value, $field);
            }
            $facts[$field] = $value;
        }

        return new self($kind, $facts);
    }

    public static function money(mixed $value, string $field): BigInteger
    {
        if (! is_string($value) || preg_match('/\A(?:0|[1-9][0-9]{0,19})\z/D', $value) !== 1) {
            throw new CorrectionError('CORRECTION_DATA_INVALID', 422, $field);
        }

        return BigInteger::of($value);
    }

    public function amount(string $field): BigInteger
    {
        if (! array_key_exists($field, $this->facts)) {
            throw new LogicException('Unknown internal correction fact.');
        }

        return self::money($this->facts[$field], $field);
    }
}
