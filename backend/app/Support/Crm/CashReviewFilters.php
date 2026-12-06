<?php

declare(strict_types=1);

namespace App\Support\Crm;

use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class CashReviewFilters
{
    /** @param array<string,mixed> $input
     * @return array{site_id:?string,kind:string,page:int}
     */
    public function parse(array $input): array
    {
        $this->known($input, ['site_id', 'kind', 'page']);
        $data = Validator::make($input, ['site_id' => ['nullable', 'uuid'],
            'kind' => ['nullable', Rule::in(['all', 'sale', 'debt', 'refund'])], 'page' => $this->pageRules()])->validate();

        return ['site_id' => isset($data['site_id']) ? strtolower($data['site_id']) : null,
            'kind' => $data['kind'] ?? 'all', 'page' => (int) ($data['page'] ?? 1)];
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
                throw ValidationException::withMessages([$key => 'Bộ lọc đối soát quỹ không được hỗ trợ.']);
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
