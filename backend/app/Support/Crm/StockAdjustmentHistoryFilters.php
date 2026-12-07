<?php

declare(strict_types=1);

namespace App\Support\Crm;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class StockAdjustmentHistoryFilters
{
    /** @param array<string,mixed> $input
     * @return array{site_id:?string,kind:string,page:int,selected_id:?string}
     */
    public function parse(array $input): array
    {
        $this->known($input, ['site_id', 'kind', 'page', 'selected_id']);
        $values = Validator::make($input, ['site_id' => ['nullable', 'uuid'],
            'kind' => ['nullable', 'string', Rule::in(['all', 'decrease', 'increase', 'reference'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000'], 'selected_id' => ['nullable', 'uuid']])->validate();

        return ['site_id' => isset($values['site_id']) ? strtolower($values['site_id']) : null, 'kind' => $values['kind'] ?? 'all',
            'page' => (int) ($values['page'] ?? 1), 'selected_id' => isset($values['selected_id']) ? strtolower($values['selected_id']) : null];
    }

    /** @param array<string,mixed> $input
     * @return array{search:string,page:int,per_page:int}
     */
    public function lookup(array $input): array
    {
        $this->known($input, ['search', 'page', 'per_page']);
        $values = Validator::make($input, ['search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000'], 'per_page' => ['nullable', 'integer', Rule::in([20])]])->validate();

        return ['search' => trim($values['search'] ?? ''), 'page' => (int) ($values['page'] ?? 1), 'per_page' => 20];
    }

    /**
     * @param  array<string,mixed>  $input
     * @param  list<string>  $allowed
     */
    private function known(array $input, array $allowed): void
    {
        foreach (array_keys($input) as $field) {
            if (! in_array($field, $allowed, true)) {
                throw ValidationException::withMessages([$field => 'Lịch sử điều chỉnh tồn không nhận trường truy vấn này.']);
            }
        }
    }
}
