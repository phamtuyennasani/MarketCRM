<?php

declare(strict_types=1);

namespace App\Support\Crm;

use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class BusinessPeriodsFilters
{
    /** @param array<string,mixed> $input
     * @return array{page:int,period_id:?string,participant_page:int}
     */
    public function parse(array $input): array
    {
        foreach (array_keys($input) as $field) {
            if (! in_array($field, ['page', 'period_id', 'participant_page'], true)) {
                throw ValidationException::withMessages([$field => 'Bộ lọc kỳ vận hành không được hỗ trợ.']);
            }
        }
        $integer = static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_int($value) && (! is_string($value) || ! ctype_digit($value))) {
                $fail('Trang phải là số nguyên.');
            }
        };
        $input = array_map(static fn (mixed $value): mixed => $value === '' ? null : $value, $input);
        $values = Validator::make($input, [
            'page' => ['nullable', $integer, 'integer', 'min:1', 'max:1000000'],
            'period_id' => ['nullable', 'uuid'],
            'participant_page' => ['nullable', $integer, 'integer', 'min:1', 'max:1000000'],
        ])->validate();

        return ['page' => (int) ($values['page'] ?? 1),
            'period_id' => isset($values['period_id']) ? strtolower($values['period_id']) : null,
            'participant_page' => (int) ($values['participant_page'] ?? 1)];
    }
}
