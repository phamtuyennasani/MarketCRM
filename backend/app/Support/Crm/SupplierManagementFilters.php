<?php

declare(strict_types=1);

namespace App\Support\Crm;

use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class SupplierManagementFilters
{
    /** @param array<string,mixed> $input
     * @return array{search:string,active:string,page:int,supplier_id:?string}
     */
    public function parse(array $input): array
    {
        foreach (array_keys($input) as $field) {
            if (! in_array($field, ['search', 'active', 'page', 'supplier_id'], true)) {
                throw ValidationException::withMessages([(string) $field => 'Bộ lọc nhà cung cấp không được hỗ trợ.']);
            }
        }
        $page = $input['page'] ?? null;
        if ($page !== null && ((! is_int($page) && ! is_string($page)) || preg_match('/\A[1-9][0-9]{0,6}\z/D', (string) $page) !== 1)) {
            throw ValidationException::withMessages(['page' => 'Trang phải là số nguyên dương.']);
        }
        $values = Validator::make($input, ['search' => ['nullable', 'string', 'max:200'],
            'active' => ['nullable', 'string', Rule::in(['all', '1', '0'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000'], 'supplier_id' => ['nullable', 'uuid']])->validate();

        return ['search' => Str::trim($values['search'] ?? ''), 'active' => $values['active'] ?? 'all',
            'page' => (int) ($values['page'] ?? 1), 'supplier_id' => isset($values['supplier_id']) ? strtolower($values['supplier_id']) : null];
    }
}
