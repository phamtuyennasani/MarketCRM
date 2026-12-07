<?php

declare(strict_types=1);

namespace App\Support\Crm;

use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class InventoryStockFilters
{
    /** @param array<string,mixed> $input
     * @return array{site_id:?string,product_id:?string,page:int,detail_product_id:?string,detail_site_id:?string}
     */
    public function parse(array $input): array
    {
        $this->known($input, ['site_id', 'product_id', 'page', 'detail_product_id', 'detail_site_id']);
        $data = Validator::make($input, ['site_id' => ['nullable', 'uuid'], 'product_id' => ['nullable', 'uuid'],
            'page' => $this->pageRules(), 'detail_product_id' => ['nullable', 'uuid'], 'detail_site_id' => ['nullable', 'uuid']])->validate();
        if (isset($data['detail_product_id']) !== isset($data['detail_site_id'])) {
            throw ValidationException::withMessages(['detail_product_id' => 'Chọn đúng cả sản phẩm và sạp để xem lô.']);
        }

        return ['site_id' => isset($data['site_id']) ? strtolower($data['site_id']) : null,
            'product_id' => isset($data['product_id']) ? strtolower($data['product_id']) : null, 'page' => (int) ($data['page'] ?? 1),
            'detail_product_id' => isset($data['detail_product_id']) ? strtolower($data['detail_product_id']) : null,
            'detail_site_id' => isset($data['detail_site_id']) ? strtolower($data['detail_site_id']) : null];
    }

    /** @param array<string,mixed> $input
     * @return array{search:string,page:int}
     */
    public function lookup(array $input): array
    {
        $this->known($input, ['search', 'page', 'per_page']);
        $data = Validator::make($input, ['search' => ['nullable', 'string', 'max:200'], 'page' => $this->pageRules(),
            'per_page' => ['sometimes', 'integer', Rule::in([20])]])->validate();

        return ['search' => trim($data['search'] ?? ''), 'page' => (int) ($data['page'] ?? 1)];
    }

    /** @param array<string,mixed> $input
     * @param  list<string>  $allowed
     */
    private function known(array $input, array $allowed): void
    {
        foreach (array_keys($input) as $key) {
            if (! in_array($key, $allowed, true)) {
                throw ValidationException::withMessages([$key => 'Bộ lọc tồn kho này không được hỗ trợ.']);
            }
        }
    }

    /** @return list<mixed> */
    private function pageRules(): array
    {
        return ['nullable', static function (string $field, mixed $value, Closure $fail): void {
            if (! is_int($value) && (! is_string($value) || ! ctype_digit($value))) {
                $fail('Trang phải là số nguyên.');
            }
        }, 'integer', 'min:1', 'max:1000000'];
    }
}
