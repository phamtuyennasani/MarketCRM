<?php

declare(strict_types=1);

namespace App\Support\Crm;

use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class ProductManagementFilters
{
    /** @param array<string,mixed> $input
     * @return array{search:string,category:?string,page:int,product_id:?string}
     */
    public function parse(array $input): array
    {
        $this->known($input, ['search', 'category', 'page', 'product_id']);
        $this->page($input['page'] ?? null);
        $values = Validator::make($input, ['search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'product_id' => ['nullable', 'uuid']])->validate();
        $category = Str::trim($values['category'] ?? '');

        return ['search' => Str::trim($values['search'] ?? ''), 'category' => $category === '' ? null : $category,
            'page' => (int) ($values['page'] ?? 1),
            'product_id' => isset($values['product_id']) && $values['product_id'] !== '' ? strtolower($values['product_id']) : null];
    }

    /** Fixed20 lookup; no site, per_page or full-catalog download switch is accepted.
     * @param  array<string,mixed>  $input
     * @return array{search:string,page:int}
     */
    public function categoryLookup(array $input): array
    {
        $this->known($input, ['search', 'page']);
        $this->page($input['page'] ?? null);
        $values = Validator::make($input, ['search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000']])->validate();

        return ['search' => Str::trim($values['search'] ?? ''), 'page' => (int) ($values['page'] ?? 1)];
    }

    /** @param array<string,mixed> $input
     * @param  list<string>  $allowed
     */
    private function known(array $input, array $allowed): void
    {
        foreach (array_keys($input) as $field) {
            if (! in_array($field, $allowed, true)) {
                throw ValidationException::withMessages([(string) $field => 'Bộ lọc quản lý sản phẩm không được hỗ trợ.']);
            }
        }
    }

    private function page(mixed $page): void
    {
        if ($page !== null && ((! is_int($page) && ! is_string($page)) || preg_match('/\A[1-9][0-9]{0,6}\z/D', (string) $page) !== 1)) {
            throw ValidationException::withMessages(['page' => 'Trang phải là số nguyên dương.']);
        }
    }
}
