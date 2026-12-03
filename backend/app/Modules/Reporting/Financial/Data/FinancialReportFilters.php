<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Financial\Data;

use App\Modules\Inventory\Queries\InventoryFilters;
use App\Support\Clock\Clock;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class FinancialReportFilters
{
    public function __construct(private InventoryFilters $times, private Clock $clock) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function validate(string $kind, array $input): array
    {
        if (! isset(FinancialReportKinds::LABELS[$kind])) {
            throw ValidationException::withMessages(['kind' => 'Loại báo cáo tài chính không hợp lệ.']);
        }
        $allowed = ['site_ids', 'as_of', 'mode', 'from_at', 'to_at', 'business_period_id', 'from_period_id', 'to_period_id',
            'seller_id', 'collector_id', 'customer_id', 'page', 'per_page'];
        foreach (array_keys($input) as $field) {
            if (! in_array($field, $allowed, true)) {
                throw ValidationException::withMessages([$field => 'Bộ lọc không thuộc báo cáo tài chính này.']);
            }
        }
        $customers = in_array($kind, ['pay_revenue', 'pay_collections', 'pay_receivables', 'pay_refunds'], true);
        $values = Validator::make($input, [
            'site_ids' => ['nullable', 'array', 'list', 'min:1', 'max:100'],
            'site_ids.*' => ['required', 'uuid', 'distinct', 'exists:sites,id'],
            'as_of' => ['nullable', 'string'], 'mode' => ['nullable', Rule::in(['ORIGINAL', 'EFFECTIVE'])],
            'from_at' => ['nullable', 'string'], 'to_at' => ['nullable', 'string'],
            'business_period_id' => ['nullable', 'uuid'], 'from_period_id' => ['nullable', 'uuid'], 'to_period_id' => ['nullable', 'uuid'],
            'seller_id' => [in_array($kind, ['pay_revenue', 'pay_collections'], true) ? 'nullable' : 'prohibited', 'uuid'],
            'collector_id' => [$kind === 'pay_collections' ? 'nullable' : 'prohibited', 'uuid'],
            'customer_id' => [$customers ? 'nullable' : 'prohibited', 'uuid'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ])->validate();
        $values = array_filter($values, fn (mixed $value): bool => $value !== null && $value !== '');
        if (isset($values['business_period_id']) && (isset($values['from_period_id']) || isset($values['to_period_id']))) {
            throw ValidationException::withMessages(['business_period_id' => 'Chọn một kỳ hoặc một khoảng kỳ.']);
        }
        foreach ([['from_period_id', 'to_period_id'], ['from_at', 'to_at']] as [$from, $to]) {
            if (isset($values[$from]) !== isset($values[$to])) {
                throw ValidationException::withMessages([$to => 'Khoảng báo cáo cần đủ hai đầu.']);
            }
        }
        if (isset($values['from_at']) && (isset($values['business_period_id']) || isset($values['from_period_id']))) {
            throw ValidationException::withMessages(['from_at' => 'Chọn khoảng ngày giờ hoặc kỳ kinh doanh.']);
        }
        foreach (['as_of', 'from_at', 'to_at'] as $field) {
            if (! isset($values[$field])) {
                continue;
            }
            $instant = $this->times->instant($values[$field], $field);
            // An exclusive date-window end may be tomorrow's local midnight.
            // The separately validated as_of always bounds the visible facts.
            if ($field !== 'to_at' && $instant > $this->clock->now()) {
                throw ValidationException::withMessages([$field => 'Mốc báo cáo không được ở tương lai.']);
            }
            $values[$field] = $instant->format('Y-m-d\TH:i:s.u\Z');
        }
        if (isset($values['from_at']) && $values['from_at'] >= $values['to_at']) {
            throw ValidationException::withMessages(['to_at' => 'Mốc kết thúc phải sau mốc bắt đầu.']);
        }
        if (isset($values['site_ids'])) {
            sort($values['site_ids'], SORT_STRING);
        }

        return $values;
    }

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function parse(string $kind, array $input): array
    {
        $values = $this->validate($kind, $input);
        $values += ['as_of' => $this->clock->now()->format('Y-m-d\TH:i:s.u\Z'), 'mode' => 'EFFECTIVE', 'page' => 1, 'per_page' => 25];
        $values['page'] = (int) $values['page'];
        $values['per_page'] = (int) $values['per_page'];
        $values['period_mode'] = isset($values['business_period_id']) ? 'ONE' : (isset($values['from_period_id']) ? 'RANGE' : (isset($values['from_at']) ? 'DATES' : 'ALL'));
        if (isset($values['from_at']) && $values['from_at'] > $values['as_of']) {
            throw ValidationException::withMessages(['from_at' => 'Mốc bắt đầu không được sau mốc dữ liệu.']);
        }

        return $values;
    }

    /** Convert a server-normalized result back to the strict request contract.
     * @param  array<string,mixed>  $normalized
     * @return array<string,mixed>
     */
    public function requestValues(array $normalized): array
    {
        unset($normalized['period_mode']);

        return $normalized;
    }
}
