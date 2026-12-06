<?php

declare(strict_types=1);

namespace App\Support\Crm;

use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class CustomerDebtFilters
{
    /** @param array<string,mixed> $input
     * @return array{search:string,site_id:?string,page:int,customer_id:?string}
     */
    public function parse(array $input): array
    {
        foreach (array_keys($input) as $field) {
            if (! in_array($field, ['search', 'site_id', 'page', 'customer_id'], true)) {
                throw ValidationException::withMessages([$field => 'Bộ lọc khách sỉ không được hỗ trợ.']);
            }
        }
        $integer = static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_int($value) && (! is_string($value) || ! ctype_digit($value))) {
                $fail('Trang phải là số nguyên.');
            }
        };
        $values = Validator::make($input, ['search' => ['nullable', 'string', 'max:200'],
            'site_id' => ['nullable', 'uuid'], 'customer_id' => ['nullable', 'uuid'],
            'page' => ['nullable', $integer, 'integer', 'min:1', 'max:1000000']])->validate();

        return ['search' => trim($values['search'] ?? ''),
            'site_id' => isset($values['site_id']) ? strtolower($values['site_id']) : null,
            'page' => (int) ($values['page'] ?? 1),
            'customer_id' => isset($values['customer_id']) ? strtolower($values['customer_id']) : null];
    }
}
