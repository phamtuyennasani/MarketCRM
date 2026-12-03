<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Queries;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/** Explicit field selection only; JSON manifests and private proof data never pass through. */
final class CashCloseResource
{
    /** @param array<string,mixed> $row
     * @param  list<string>  $fields
     * @return array<string,mixed>
     */
    public static function fields(array $row, array $fields): array
    {
        $result = [];
        foreach ($fields as $field) {
            if (! array_key_exists($field, $row)) {
                continue;
            }
            $value = $row[$field];
            if ((is_string($value) || $value instanceof DateTimeInterface) && (str_ends_with($field, '_at') || $field === 'cutoff_at')) {
                $value = ($value instanceof DateTimeInterface ? CarbonImmutable::instance($value) : CarbonImmutable::parse($value))
                    ->utc()->format('Y-m-d\TH:i:s.u\Z');
            }
            $result[$field] = $value;
        }

        return $result;
    }
}
