<?php

declare(strict_types=1);

namespace App\Support\Crm;

use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SiteManagementFilters
{
    /** @param array<string,mixed> $input
     * @return array{search:string,active:string,page:int,selected_id:?string,mode:string}
     */
    public function parse(array $input, ?string $record = null): array
    {
        foreach (array_keys($input) as $field) {
            if (! in_array($field, ['search', 'active', 'page', 'selected_id', 'mode'], true)) {
                throw ValidationException::withMessages([(string) $field => 'Bộ lọc không được hỗ trợ.']);
            }
        }
        if ($record !== null) {
            if ($record === 'create') {
                if (($input['selected_id'] ?? null) !== null) {
                    throw ValidationException::withMessages(['selected_id' => 'Tạo sạp mới không chọn một sạp hiện có.']);
                }
                $input['mode'] = 'create';
                $input['selected_id'] = null;
            } else {
                $input['mode'] = 'edit';
                $input['selected_id'] = $record;
            }
        }
        if (isset($input['page']) && ((! is_int($input['page']) && ! is_string($input['page']))
            || preg_match('/\A[1-9][0-9]{0,6}\z/D', (string) $input['page']) !== 1)) {
            throw ValidationException::withMessages(['page' => 'Trang phải là số nguyên dương.']);
        }
        $values = Validator::make($input, ['search' => ['nullable', 'string', 'max:200'],
            'active' => ['nullable', 'in:all,1,0'], 'page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'selected_id' => ['nullable', 'uuid'], 'mode' => ['nullable', 'in:edit,create']])->validate();
        $mode = $values['mode'] ?? 'edit';
        if ($mode === 'create' && ($values['selected_id'] ?? null) !== null) {
            throw ValidationException::withMessages(['selected_id' => 'Tạo sạp mới không chọn một sạp hiện có.']);
        }

        return ['search' => Str::trim($values['search'] ?? ''), 'active' => $values['active'] ?? 'all',
            'page' => (int) ($values['page'] ?? 1), 'selected_id' => isset($values['selected_id']) ? strtolower($values['selected_id']) : null, 'mode' => $mode];
    }
}
