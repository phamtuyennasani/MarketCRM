<?php

declare(strict_types=1);

namespace App\Support\Crm;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** The source has no body search, type, status or site filter. */
final readonly class ReasonCatalogFilters
{
    /** @param array<string,mixed> $input
     * @return array{page:int,reason_id:?string}
     */
    public function parse(array $input): array
    {
        foreach (array_keys($input) as $field) {
            if (! in_array($field, ['page', 'reason_id'], true)) {
                throw ValidationException::withMessages([(string) $field => 'Bộ lọc danh mục lý do không được hỗ trợ.']);
            }
        }
        $page = $input['page'] ?? 1;
        if ((! is_int($page) && ! is_string($page)) || preg_match('/\A[1-9][0-9]{0,6}\z/D', (string) $page) !== 1) {
            throw ValidationException::withMessages(['page' => 'Trang phải là số nguyên dương.']);
        }
        $values = Validator::make([...$input, 'page' => $page], [
            'page' => ['required', 'integer', 'min:1', 'max:1000000'],
            'reason_id' => ['nullable', 'uuid'],
        ])->validate();

        return ['page' => (int) $values['page'],
            'reason_id' => isset($values['reason_id']) && $values['reason_id'] !== '' ? strtolower($values['reason_id']) : null];
    }
}
