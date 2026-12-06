<?php

declare(strict_types=1);

namespace App\Support\Crm;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class LotPricingFilters
{
    /** @param array<string,mixed> $input
     * @return array{site_id:?string,supplier_id:?string,status:string,include_sold_out:bool,page:int,history_page:int}
     */
    public function parse(array $input): array
    {
        $input = array_map(fn (mixed $value): mixed => $value === '' ? null : $value, $input);
        if (isset($input['include_sold_out']) && in_array($input['include_sold_out'], ['true', 'false'], true)) {
            $input['include_sold_out'] = $input['include_sold_out'] === 'true';
        }
        foreach (array_keys($input) as $field) {
            if (! in_array($field, ['site_id', 'supplier_id', 'status', 'include_sold_out', 'page', 'history_page'], true)) {
                throw ValidationException::withMessages([$field => 'Bộ lọc giá lô không được hỗ trợ.']);
            }
        }
        $values = Validator::make($input, ['site_id' => ['nullable', 'uuid'], 'supplier_id' => ['nullable', 'uuid'],
            'status' => ['nullable', Rule::in(['PENDING', 'ALL'])], 'include_sold_out' => ['sometimes', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'history_page' => ['nullable', 'integer', 'min:1', 'max:1000000']])->validate();

        return ['site_id' => isset($values['site_id']) ? strtolower($values['site_id']) : null,
            'supplier_id' => isset($values['supplier_id']) ? strtolower($values['supplier_id']) : null,
            'status' => $values['status'] ?? 'PENDING', 'include_sold_out' => (bool) ($values['include_sold_out'] ?? true),
            'page' => (int) ($values['page'] ?? 1), 'history_page' => (int) ($values['history_page'] ?? 1)];
    }
}
