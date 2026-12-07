<?php

declare(strict_types=1);

namespace App\Support\Crm;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class CustomerProfileFilters
{
    /** @param array<string,mixed> $input
     * @return array{customer_id:?string,site_id:?string,ledger_page:int}
     */
    public function parse(array $input): array
    {
        foreach (array_keys($input) as $field) {
            if (! in_array($field, ['customer_id', 'site_id', 'ledger_page'], true)) {
                throw ValidationException::withMessages([(string) $field => 'Bộ lọc hồ sơ khách hàng không được hỗ trợ.']);
            }
        }
        $page = $input['ledger_page'] ?? null;
        if ($page !== null && ((! is_int($page) && ! is_string($page)) || preg_match('/\A[1-9][0-9]{0,6}\z/D', (string) $page) !== 1)) {
            throw ValidationException::withMessages(['ledger_page' => 'Trang sổ biến động phải là số nguyên dương.']);
        }
        $values = Validator::make($input, ['customer_id' => ['nullable', 'uuid'], 'site_id' => ['nullable', 'uuid'],
            'ledger_page' => ['nullable', 'integer', 'min:1', 'max:1000000']])->validate();

        return ['customer_id' => isset($values['customer_id']) && $values['customer_id'] !== '' ? strtolower($values['customer_id']) : null,
            'site_id' => isset($values['site_id']) && $values['site_id'] !== '' ? strtolower($values['site_id']) : null,
            'ledger_page' => (int) ($values['ledger_page'] ?? 1)];
    }
}
