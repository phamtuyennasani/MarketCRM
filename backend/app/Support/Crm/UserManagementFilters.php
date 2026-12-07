<?php

declare(strict_types=1);

namespace App\Support\Crm;

use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class UserManagementFilters
{
    /** @param array<string,mixed> $input
     * @return array{user_id:?string,history_page:int}
     */
    public function parse(array $input): array
    {
        $this->keys($input, ['user_id', 'history_page']);
        $this->page($input['history_page'] ?? null, 'history_page');
        $values = Validator::make($input, ['user_id' => ['nullable', 'uuid'],
            'history_page' => ['nullable', 'integer', 'min:1', 'max:1000000']])->validate();

        return ['user_id' => isset($values['user_id']) ? strtolower($values['user_id']) : null,
            'history_page' => (int) ($values['history_page'] ?? 1)];
    }

    /** @param array<string,mixed> $input
     * @return array{search:string,page:int,selected_id:?string}
     */
    public function parseLookup(array $input, bool $selection = false): array
    {
        $this->keys($input, $selection ? ['search', 'page', 'per_page', 'selected_id'] : ['search', 'page', 'per_page']);
        $this->page($input['page'] ?? null, 'page');
        if (array_key_exists('per_page', $input) && $input['per_page'] !== 20 && $input['per_page'] !== '20') {
            throw ValidationException::withMessages(['per_page' => 'Danh sách chọn dùng 20 kết quả mỗi trang.']);
        }
        $values = Validator::make($input, ['search' => ['nullable', 'string', 'max:200'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000'], 'selected_id' => ['nullable', 'uuid']])->validate();

        return ['search' => Str::trim($values['search'] ?? ''), 'page' => (int) ($values['page'] ?? 1),
            'selected_id' => isset($values['selected_id']) ? strtolower($values['selected_id']) : null];
    }

    private function page(mixed $value, string $field): void
    {
        if ($value !== null && ((! is_int($value) && ! is_string($value))
            || preg_match('/\A[1-9][0-9]{0,6}\z/D', (string) $value) !== 1)) {
            throw ValidationException::withMessages([$field => 'Trang phải là số nguyên dương.']);
        }
    }

    /** @param array<string,mixed> $input
     * @param  list<string>  $allowed
     */
    private function keys(array $input, array $allowed): void
    {
        foreach (array_keys($input) as $field) {
            if (! in_array($field, $allowed, true)) {
                throw ValidationException::withMessages([(string) $field => 'Bộ lọc không được hỗ trợ.']);
            }
        }
    }
}
