<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Data;

use App\Modules\Inventory\Queries\InventoryFilters;
use App\Support\Clock\Clock;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ReportFilters
{
    public const array KINDS = ['dashboard', 'sales', 'stock', 'costs', 'waste', 'transfers'];

    public function __construct(private InventoryFilters $times, private Clock $clock) {}

    /** Validate raw input without inventing clock defaults before idempotent replay.
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function validate(string $kind, array $input): array
    {
        if (! in_array($kind, self::KINDS, true)) {
            throw ValidationException::withMessages(['kind' => 'Loại báo cáo không hợp lệ.']);
        }
        $allowed = ['site_ids', 'product_id', 'lot_id', 'supplier_id', 'condition', 'as_of', 'cost_as_of', 'from_at',
            'business_period_id', 'from_period_id', 'to_period_id', 'seller_id', 'customer_id', 'include_costs', 'page', 'per_page'];
        foreach (array_keys($input) as $field) {
            if (! in_array($field, $allowed, true)) {
                throw ValidationException::withMessages([$field => 'Bộ lọc không thuộc báo cáo này.']);
            }
        }
        $sales = in_array($kind, ['dashboard', 'sales', 'costs'], true);
        $data = Validator::make($input, [
            'site_ids' => ['nullable', 'array', 'list', 'min:1', 'max:100'], 'site_ids.*' => ['required', 'uuid', 'distinct', 'exists:sites,id'],
            'product_id' => ['nullable', 'uuid'], 'lot_id' => ['nullable', 'uuid'], 'supplier_id' => ['nullable', 'uuid'],
            'condition' => [in_array($kind, ['sales', 'transfers'], true) ? 'prohibited' : 'nullable', Rule::in(['SELLABLE', 'HOLD'])],
            'as_of' => ['nullable', 'string'], 'cost_as_of' => ['nullable', 'string'], 'from_at' => [$kind === 'sales' ? 'prohibited' : 'nullable', 'string'],
            'business_period_id' => [$sales ? 'nullable' : 'prohibited', 'uuid'],
            'from_period_id' => [$sales ? 'nullable' : 'prohibited', 'uuid'], 'to_period_id' => [$sales ? 'nullable' : 'prohibited', 'uuid'],
            'seller_id' => [$sales ? 'nullable' : 'prohibited', 'uuid'], 'customer_id' => [$sales ? 'nullable' : 'prohibited', 'uuid'],
            'include_costs' => ['nullable', 'boolean'], 'page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ])->validate();
        $data = array_filter($data, fn ($value): bool => $value !== null && $value !== '');
        if (isset($data['business_period_id']) && (isset($data['from_period_id']) || isset($data['to_period_id']))) {
            throw ValidationException::withMessages(['business_period_id' => 'Chọn một kỳ hoặc một khoảng kỳ.']);
        }
        if (isset($data['from_period_id']) !== isset($data['to_period_id'])) {
            throw ValidationException::withMessages(['to_period_id' => 'Khoảng kỳ cần đủ kỳ bắt đầu và kết thúc.']);
        }
        foreach (['as_of', 'cost_as_of', 'from_at'] as $field) {
            if (isset($data[$field])) {
                $instant = $this->times->instant($data[$field], $field);
                if ($instant > $this->clock->now()) {
                    throw ValidationException::withMessages([$field => 'Mốc báo cáo không được ở tương lai.']);
                }
                $data[$field] = $instant->format('Y-m-d\TH:i:s.u\Z');
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function parse(string $kind, array $input): array
    {
        $data = $this->validate($kind, $input);
        $now = $this->clock->now()->format('Y-m-d\TH:i:s.u\Z');
        $data += ['as_of' => $now, 'cost_as_of' => $now, 'include_costs' => true, 'page' => 1, 'per_page' => 25];
        $data['page'] = (int) $data['page'];
        $data['per_page'] = (int) $data['per_page'];
        $data['include_costs'] = (bool) $data['include_costs'];
        $data['period_mode'] = isset($data['business_period_id']) ? 'ONE' : (isset($data['from_period_id']) ? 'RANGE' : 'ALL');
        if (isset($data['from_at']) && $data['from_at'] > $data['as_of']) {
            throw ValidationException::withMessages(['from_at' => 'Mốc bắt đầu phải không muộn hơn mốc tồn.']);
        }

        return $data;
    }
}
