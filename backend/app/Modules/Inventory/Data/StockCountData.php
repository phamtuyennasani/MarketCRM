<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Data;

use App\Support\Decimal\Quantity;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OverflowException;

final class StockCountData
{
    /** @param array<string, mixed> $input
     * @return array{site_id: string, expected_shift_id: string, version: int, attachment_ids: list<string>}
     */
    public static function begin(array $input): array
    {
        self::allow($input, ['site_id', 'expected_shift_id', 'version', 'attachment_ids']);
        $data = Validator::make($input, [
            'site_id' => ['required', 'uuid', 'exists:sites,id'],
            'expected_shift_id' => ['required', 'uuid'], 'version' => ['required', 'integer', 'min:1'],
            ...self::attachmentRules(),
        ])->validate();

        return ['site_id' => $data['site_id'], 'expected_shift_id' => $data['expected_shift_id'],
            'version' => (int) $data['version'], 'attachment_ids' => $data['attachment_ids'] ?? []];
    }

    /** @param array<string, mixed> $input
     * @return array{version: int, lines: list<array{id: string, actual_qty: ?string, new_waste_qty: string, waste_reason_id: ?string, adjustment_reason_id: ?string, verification_note: ?string, notes: ?string}>, attachment_ids?: list<string>, physical_lots?:list<array{lot_id:string,physical_qty:?string,separation_confirmed:bool}>}
     */
    public static function save(array $input): array
    {
        self::allow($input, ['version', 'lines', 'attachment_ids', 'physical_lots']);
        $data = Validator::make($input, [
            'version' => ['required', 'integer', 'min:1'], 'lines' => ['present', 'array', 'list', 'max:10000'],
            'lines.*' => ['required', 'array:id,actual_qty,new_waste_qty,waste_reason_id,adjustment_reason_id,verification_note,notes'],
            'lines.*.id' => ['required', 'uuid', 'distinct:strict'],
            'lines.*.actual_qty' => ['present', 'nullable', 'string'],
            'lines.*.new_waste_qty' => ['required', 'string'],
            'lines.*.waste_reason_id' => ['nullable', 'uuid'],
            'lines.*.adjustment_reason_id' => ['nullable', 'uuid'],
            'lines.*.verification_note' => ['nullable', 'string', 'max:2000'], 'lines.*.notes' => ['nullable', 'string', 'max:5000'],
            'physical_lots' => ['sometimes', 'array', 'list', 'max:10000'],
            'physical_lots.*' => ['required', 'array:lot_id,physical_qty,separation_confirmed'],
            'physical_lots.*.lot_id' => ['required', 'uuid', 'distinct:strict'],
            'physical_lots.*.physical_qty' => ['present', 'nullable', 'string'],
            'physical_lots.*.separation_confirmed' => ['present', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! is_bool($value)) {
                    $fail('Xác nhận tách hàng phải là true hoặc false.');
                }
            }],
            ...self::attachmentRules(),
        ])->validate();
        $lines = [];
        foreach ($data['lines'] as $index => $line) {
            $lines[] = ['id' => $line['id'],
                'actual_qty' => $line['actual_qty'] === null ? null : self::quantity($line['actual_qty'], 'lines.'.$index.'.actual_qty'),
                'new_waste_qty' => self::quantity($line['new_waste_qty'], 'lines.'.$index.'.new_waste_qty'),
                'waste_reason_id' => $line['waste_reason_id'] ?? null, 'adjustment_reason_id' => $line['adjustment_reason_id'] ?? null,
                'verification_note' => self::text($line['verification_note'] ?? null), 'notes' => self::text($line['notes'] ?? null)];
        }
        $normalized = ['version' => (int) $data['version'], 'lines' => $lines];
        if (array_key_exists('attachment_ids', $data)) {
            $normalized['attachment_ids'] = $data['attachment_ids'];
        }
        if (array_key_exists('physical_lots', $data)) {
            $normalized['physical_lots'] = [];
            foreach ($data['physical_lots'] as $index => $row) {
                $normalized['physical_lots'][] = ['lot_id' => $row['lot_id'],
                    'physical_qty' => $row['physical_qty'] === null ? null : self::quantity($row['physical_qty'], 'physical_lots.'.$index.'.physical_qty'),
                    'separation_confirmed' => $row['separation_confirmed']];
            }
        }

        return $normalized;
    }

    /** @param array<string, mixed> $input
     * @return array{version: int, reason?: string}
     */
    public static function transition(array $input, bool $returning = false): array
    {
        self::allow($input, $returning ? ['version', 'reason'] : ['version']);
        $data = Validator::make($input, ['version' => ['required', 'integer', 'min:1'],
            ...($returning ? ['reason' => ['required', 'string', 'max:2000']] : []),
        ])->validate();
        $normalized = ['version' => (int) $data['version']];
        if ($returning) {
            $reason = self::text($data['reason']);
            if ($reason === null) {
                throw ValidationException::withMessages(['reason' => 'Cần lý do trả lại để người đếm sửa số liệu.']);
            }
            $normalized['reason'] = $reason;
        }

        return $normalized;
    }

    /** @param array<string, mixed> $input
     * @return array{stock_count_id: string, stock_count_version: int, version: int,cash_count_id?:string,cash_count_version?:int}
     */
    public static function close(array $input): array
    {
        $cashFields = config('crm.schema_profile') === 'full' ? ['cash_count_id', 'cash_count_version'] : [];
        self::allow($input, ['stock_count_id', 'stock_count_version', 'version', ...$cashFields]);
        $data = Validator::make($input, ['stock_count_id' => ['required', 'uuid'],
            'stock_count_version' => ['required', 'integer', 'min:1'], 'version' => ['required', 'integer', 'min:1'],
            'cash_count_id' => ['sometimes', 'required', 'uuid', 'required_with:cash_count_version'],
            'cash_count_version' => ['sometimes', 'required', 'integer', 'min:1', 'max:4294967294', 'required_with:cash_count_id'],
        ])->validate();

        return ['stock_count_id' => $data['stock_count_id'], 'stock_count_version' => (int) $data['stock_count_version'], 'version' => (int) $data['version'],
            ...(isset($data['cash_count_id']) ? ['cash_count_id' => $data['cash_count_id'], 'cash_count_version' => (int) $data['cash_count_version']] : [])];
    }

    /** @return array<string, list<string>> */
    private static function attachmentRules(): array
    {
        return ['attachment_ids' => ['sometimes', 'array', 'list', 'max:10'], 'attachment_ids.*' => ['required', 'uuid', 'distinct:strict']];
    }

    /** @param array<string, mixed> $input
     * @param  list<string>  $fields
     */
    private static function allow(array $input, array $fields): void
    {
        foreach (array_keys($input) as $field) {
            if (! in_array($field, $fields, true)) {
                throw ValidationException::withMessages([$field => 'Trường không được hỗ trợ.']);
            }
        }
    }

    private static function quantity(string $value, string $field): string
    {
        try {
            $qty = Quantity::of($value);
            if ($qty->isNegative()) {
                throw new InvalidArgumentException;
            }

            return $qty->toString();
        } catch (InvalidArgumentException|OverflowException) {
            throw ValidationException::withMessages([$field => 'Kg phải từ 0 trở lên, dùng dấu chấm và tối đa 3 số lẻ.']);
        }
    }

    private static function text(?string $value): ?string
    {
        return $value === null || trim($value) === '' ? null : trim($value);
    }
}
