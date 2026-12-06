<?php

declare(strict_types=1);

namespace App\Support\Crm;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class PurchasingFilters
{
    /** @param array<string,mixed> $input
     * @return array{search:string,site_id:?string,status:string,page:int}
     */
    public function parse(array $input): array
    {
        $input = array_map(fn (mixed $value): mixed => $value === '' ? null : $value, $input);
        foreach (array_keys($input) as $field) {
            if (! in_array($field, ['search', 'site_id', 'status', 'page'], true)) {
                throw ValidationException::withMessages([$field => 'Bộ lọc không được hỗ trợ.']);
            }
        }
        $values = Validator::make($input, ['search' => ['nullable', 'string', 'max:100'],
            'site_id' => ['nullable', 'uuid'], 'status' => ['nullable', Rule::in(['ALL', 'DRAFT', 'WAITING', 'CONFIRMED', 'SHORT'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000']])->validate();

        return ['search' => trim($values['search'] ?? ''), 'site_id' => isset($values['site_id']) ? strtolower($values['site_id']) : null,
            'status' => $values['status'] ?? 'ALL', 'page' => (int) ($values['page'] ?? 1)];
    }
}
