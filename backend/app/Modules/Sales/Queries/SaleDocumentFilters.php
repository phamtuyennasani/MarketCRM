<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Modules\Inventory\Queries\InventoryFilters;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class SaleDocumentFilters
{
    public function __construct(private InventoryFilters $times) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function parse(array $input, bool $corrections = false, bool $allowAllSites = false): array
    {
        foreach (array_keys($input) as $field) {
            if (! in_array($field, ['site_id', 'sale_id', 'shift_id', 'business_period_id', 'search', 'from_at', 'to_at', 'page', 'per_page', ...($corrections ? ['type'] : [])], true)) {
                throw ValidationException::withMessages([$field => 'Bộ lọc chứng từ bán không được hỗ trợ.']);
            }
        }
        $values = Validator::make($input, ['site_id' => [$allowAllSites ? 'nullable' : 'required', 'uuid'], 'sale_id' => ['nullable', 'uuid'], 'shift_id' => ['nullable', 'uuid'],
            'business_period_id' => ['nullable', 'uuid'], 'search' => ['nullable', 'string', 'max:100'],
            'from_at' => ['nullable', 'string'], 'to_at' => ['nullable', 'string'], ...($corrections ? ['type' => ['nullable', Rule::in(['VOID', 'PRICE'])]] : []),
        ])->validate();
        foreach (['from_at', 'to_at'] as $field) {
            if (isset($values[$field])) {
                $values[$field] = $this->times->instant($values[$field], $field)->format('Y-m-d\TH:i:s.u\Z');
            }
        }
        if (isset($values['from_at'], $values['to_at']) && $values['from_at'] > $values['to_at']) {
            throw ValidationException::withMessages(['to_at' => 'Mốc kết thúc phải từ mốc bắt đầu trở đi.']);
        }

        return $values;
    }
}
