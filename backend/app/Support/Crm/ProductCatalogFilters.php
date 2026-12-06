<?php

declare(strict_types=1);

namespace App\Support\Crm;

use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ProductCatalogFilters
{
    /** @param array<string,mixed> $input
     * @return array{search:string,active:string,page:int}
     */
    public function parse(array $input): array
    {
        foreach (array_keys($input) as $field) {
            if (! in_array($field, ['search', 'active', 'page'], true)) {
                throw ValidationException::withMessages([$field => 'Bộ lọc sản phẩm không được hỗ trợ.']);
            }
        }
        $integer = static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_int($value) && (! is_string($value) || ! ctype_digit($value))) {
                $fail('Trang phải là số nguyên.');
            }
        };
        $values = Validator::make($input, ['search' => ['nullable', 'string', 'max:200'],
            'active' => ['nullable', Rule::in(['all', '1', '0'])],
            'page' => ['nullable', $integer, 'integer', 'min:1', 'max:1000000']])->validate();

        return ['search' => trim($values['search'] ?? ''), 'active' => $values['active'] ?? 'all', 'page' => (int) ($values['page'] ?? 1)];
    }
}
