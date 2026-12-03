<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Data;

use App\Modules\Payments\CashClose\Math\ExactMoney;

final readonly class CashCountData
{
    /** @param array<string,string> $values */
    private function __construct(public array $values) {}

    /** These are already-proven source totals, never trusted public request totals.
     * @param  array<string,mixed>  $input
     */
    public static function from(array $input): self
    {
        $fields = ['opening_amount', 'retained_receipts_amount', 'funding_amount', 'actual_payout_amount',
            'actual_remittance_amount', 'applied_same_origin_correction_delta', 'counted_amount'];
        ExactMoney::fields($input, $fields);
        $values = [];
        foreach ($fields as $field) {
            $values[$field] = in_array($field, ['opening_amount', 'counted_amount'], true)
                ? ExactMoney::input($input[$field], $field)
                : ExactMoney::aggregate($input[$field], $field, $field === 'applied_same_origin_correction_delta');
        }

        return new self($values);
    }
}
