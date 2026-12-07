<?php

declare(strict_types=1);

namespace App\Support\Crm;

use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class ReturnReviewFilters
{
    /** @param array<string,mixed> $input
     * @return array{site_id:?string,group:string,page:int,selected_id:?string}
     */
    public function parse(array $input): array
    {
        $this->known($input, ['site_id', 'group', 'page', 'selected_id']);
        $values = Validator::make($input, ['site_id' => ['nullable', 'uuid'], 'group' => ['nullable', Rule::in(['all', 'legacy', 'void'])],
            'page' => $this->pageRules(), 'selected_id' => ['nullable', 'uuid']])->validate();

        return ['site_id' => isset($values['site_id']) ? strtolower($values['site_id']) : null, 'group' => $values['group'] ?? 'all',
            'page' => (int) ($values['page'] ?? 1), 'selected_id' => isset($values['selected_id']) ? strtolower($values['selected_id']) : null];
    }

    /** @param array<string,mixed> $input
     * @return array{search:string,page:int,per_page:int}
     */
    public function lookup(array $input): array
    {
        $this->known($input, ['search', 'page', 'per_page']);
        $values = Validator::make($input, ['search' => ['nullable', 'string', 'max:100'], 'page' => $this->pageRules(),
            'per_page' => ['nullable', 'integer', Rule::in([20])]])->validate();

        return ['search' => trim($values['search'] ?? ''), 'page' => (int) ($values['page'] ?? 1), 'per_page' => 20];
    }

    /** @param array<string,mixed> $input
     * @param  list<string>  $allowed
     */
    private function known(array $input, array $allowed): void
    {
        foreach (array_keys($input) as $field) {
            if (! in_array($field, $allowed, true)) {
                throw ValidationException::withMessages([$field => 'Bộ lọc trả hàng và cấn nợ không được hỗ trợ.']);
            }
        }
    }

    /** @return list<mixed> */
    private function pageRules(): array
    {
        return ['nullable', static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_int($value) && (! is_string($value) || ! ctype_digit($value))) {
                $fail('Trang phải là số nguyên.');
            }
        }, 'integer', 'min:1', 'max:1000000'];
    }
}
