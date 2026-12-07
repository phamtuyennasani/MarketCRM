<?php

declare(strict_types=1);

namespace App\Support\Crm;

use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RoleManagementFilters
{
    /** @param array<string,mixed> $input
     * @return array{role_id:?string}
     */
    public function parse(array $input): array
    {
        $this->keys($input, ['role_id']);
        $values = Validator::make($input, ['role_id' => ['nullable', 'uuid']])->validate();

        return ['role_id' => isset($values['role_id']) ? strtolower($values['role_id']) : null];
    }

    /** @param array<string,mixed> $input
     * @return array{search:string,page:int,selected_id:?string}
     */
    public function parseLookup(array $input): array
    {
        $this->keys($input, ['search', 'page', 'per_page', 'selected_id']);
        $page = $input['page'] ?? null;
        if ($page !== null && ((! is_int($page) && ! is_string($page))
            || preg_match('/\A[1-9][0-9]{0,6}\z/D', (string) $page) !== 1)) {
            throw ValidationException::withMessages(['page' => 'Trang phải là số nguyên dương.']);
        }
        if (array_key_exists('per_page', $input) && $input['per_page'] !== 20 && $input['per_page'] !== '20') {
            throw ValidationException::withMessages(['per_page' => 'Danh sách chọn dùng 20 kết quả mỗi trang.']);
        }
        $values = Validator::make($input, ['search' => ['nullable', 'string', 'max:200'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000'], 'selected_id' => ['nullable', 'uuid']])->validate();

        return ['search' => Str::trim($values['search'] ?? ''), 'page' => (int) ($values['page'] ?? 1),
            'selected_id' => isset($values['selected_id']) ? strtolower($values['selected_id']) : null];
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
