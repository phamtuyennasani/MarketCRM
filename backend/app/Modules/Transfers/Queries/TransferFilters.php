<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Queries;

use App\Modules\Inventory\Queries\InventoryFilters;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class TransferFilters
{
    public function __construct(private InventoryFilters $times) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function parse(array $input, bool $discrepancies = false, bool $allowAllSites = false): array
    {
        $extra = $discrepancies ? ['type', 'transfer_id'] : ['direction', 'source_site_id', 'destination_site_id'];
        foreach (array_keys($input) as $field) {
            if (! in_array($field, ['site_id', 'status', 'product_id', 'lot_id', 'search', 'from_at', 'to_at', 'page', 'per_page', ...$extra], true)) {
                throw ValidationException::withMessages([$field => 'Bộ lọc điều chuyển không được hỗ trợ.']);
            }
        }
        $rules = ['site_id' => [$allowAllSites ? 'nullable' : 'required', 'uuid'], 'product_id' => ['nullable', 'uuid'], 'lot_id' => ['nullable', 'uuid'],
            'search' => ['nullable', 'string', 'max:100'], 'from_at' => ['nullable', 'string'], 'to_at' => ['nullable', 'string']];
        $rules += $discrepancies
            ? ['status' => ['nullable', Rule::in(['OPEN', 'RESOLVED'])], 'type' => ['nullable', Rule::in(['SHORT', 'EXCESS'])], 'transfer_id' => ['nullable', 'uuid']]
            : ['status' => ['nullable', Rule::in(['DRAFT', 'CANCELLED', 'IN_TRANSIT', 'PARTIALLY_RECEIVED', 'DISCREPANCY', 'COMPLETED'])],
                'direction' => ['nullable', Rule::in(['ALL', 'OUTGOING', 'INCOMING'])], 'source_site_id' => ['nullable', 'uuid'], 'destination_site_id' => ['nullable', 'uuid']];
        $values = Validator::make($input, $rules)->validate();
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
