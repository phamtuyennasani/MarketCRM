<?php

declare(strict_types=1);

namespace App\Modules\Sales\Data;

use App\Support\Decimal\Quantity;
use App\Support\Decimal\UnitPrice;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OverflowException;

final class SaleCorrectionData
{
    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function from(array $input, string $kind, bool $posting = false): array
    {
        if (! in_array($kind, ['VOID', 'RETURN', 'PRICE'], true)) {
            throw new InvalidArgumentException('Unsupported sale correction.');
        }
        $fields = ['site_id', 'expected_shift_id', 'reason', 'notes'];
        $rules = ['site_id' => ['required', 'uuid', 'exists:sites,id'], 'expected_shift_id' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'max:2000'], 'notes' => ['nullable', 'string', 'max:5000']];
        if ($kind === 'VOID') {
            $fields = [...$fields, 'confirmed_not_delivered', 'source_fingerprint'];
            $rules += ['confirmed_not_delivered' => ['required', 'boolean'], 'source_fingerprint' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/D']];
        } elseif ($kind === 'RETURN') {
            $fields = [...$fields, 'lines', 'attachment_ids', 'expected_account_version', 'recipient_reference'];
            $rules += ['lines' => ['required', 'array', 'list', 'min:1', 'max:300'],
                'attachment_ids' => ['sometimes', 'array', 'list', 'max:10'], 'attachment_ids.*' => ['required', 'uuid', 'distinct:strict'],
                'expected_account_version' => ['nullable', 'integer', 'min:1'],
                'recipient_reference' => ['nullable', 'string', 'max:191']];
        } else {
            $fields[] = 'groups';
            $rules['groups'] = ['required', 'array', 'list', 'min:1', 'max:100'];
            if ($posting) {
                $fields[] = 'confirmed_price_change';
                $rules['confirmed_price_change'] = ['required', 'boolean'];
            }
        }
        if ($posting && $kind !== 'VOID') {
            $fields[] = 'preview_token';
            $rules['preview_token'] = ['required', 'string', 'max:10000'];
        }
        self::allow($input, $fields);
        $values = Validator::make($input, $rules)->validate();
        if (trim($values['reason']) === '') {
            throw ValidationException::withMessages(['reason' => 'Cần ghi rõ lý do.']);
        }
        $values['notes'] ??= null;
        if ($kind === 'VOID' && $values['confirmed_not_delivered'] !== true) {
            throw ValidationException::withMessages(['confirmed_not_delivered' => 'Cần xác nhận toàn bộ hàng chưa giao.']);
        }
        if ($kind === 'PRICE' && $posting && $values['confirmed_price_change'] !== true) {
            throw ValidationException::withMessages(['confirmed_price_change' => 'Cần xác nhận nội dung và chênh lệch giá đã xem trước.']);
        }
        if ($kind === 'RETURN') {
            $lines = [];
            foreach ($values['lines'] as $index => $raw) {
                $prefix = 'lines.'.$index.'.';
                $line = self::row($raw, ['sale_item_id', 'qty', 'disposition', 'waste_reason_id', 'notes'], [
                    'sale_item_id' => ['required', 'uuid'], 'qty' => ['required', 'string'],
                    'disposition' => ['required', Rule::in(['SELLABLE', 'HOLD', 'DESTROY'])],
                    'waste_reason_id' => ['nullable', 'uuid'], 'notes' => ['nullable', 'string', 'max:5000'],
                ], $prefix);
                try {
                    $qty = Quantity::of($line['qty']);
                    if (! $qty->isPositive()) {
                        throw new InvalidArgumentException;
                    }
                    $line['qty'] = $qty->toString();
                } catch (InvalidArgumentException|OverflowException) {
                    throw ValidationException::withMessages([$prefix.'qty' => 'Kg nhận trả phải lớn hơn 0, là chuỗi và tối đa 3 số lẻ.']);
                }
                $line['waste_reason_id'] ??= null;
                $line['notes'] ??= null;
                if (($line['disposition'] === 'DESTROY') !== ($line['waste_reason_id'] !== null)) {
                    throw ValidationException::withMessages([$prefix.'waste_reason_id' => 'Chỉ hàng hủy ngay cần một lý do hao hụt.']);
                }
                $lines[] = $line;
            }
            $values['lines'] = $lines;
            $values['attachment_ids'] ??= [];
            $values['expected_account_version'] = isset($values['expected_account_version']) ? (int) $values['expected_account_version'] : null;
            $recipient = is_string($values['recipient_reference'] ?? null) ? trim($values['recipient_reference']) : '';
            $values['recipient_reference'] = $recipient !== '' ? $recipient : null;
        } elseif ($kind === 'PRICE') {
            $groups = [];
            $seen = [];
            foreach ($values['groups'] as $index => $raw) {
                $prefix = 'groups.'.$index.'.';
                $group = self::row($raw, ['sale_group_id', 'new_unit_price'], ['sale_group_id' => ['required', 'uuid'], 'new_unit_price' => ['required', 'string']], $prefix);
                if (isset($seen[$group['sale_group_id']])) {
                    throw ValidationException::withMessages([$prefix.'sale_group_id' => 'Mỗi nhóm giá chỉ xuất hiện một lần.']);
                }
                $seen[$group['sale_group_id']] = true;
                try {
                    $price = UnitPrice::of($group['new_unit_price']);
                    if ($price->isNegative()) {
                        throw new InvalidArgumentException;
                    }
                    $group['new_unit_price'] = $price->toString();
                } catch (InvalidArgumentException|OverflowException) {
                    throw ValidationException::withMessages([$prefix.'new_unit_price' => 'Giá mới phải không âm, là chuỗi và tối đa 4 số lẻ.']);
                }
                $groups[] = $group;
            }
            $values['groups'] = $groups;
        }

        return $values;
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function previewPayload(array $data): array
    {
        unset($data['preview_token'], $data['confirmed_price_change'], $data['expected_account_version'], $data['recipient_reference']);

        return $data;
    }

    /** @param list<string> $fields
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    private static function row(mixed $raw, array $fields, array $rules, string $prefix): array
    {
        if (! is_array($raw)) {
            throw ValidationException::withMessages([rtrim($prefix, '.') => 'Dòng không hợp lệ.']);
        }
        self::allow($raw, $fields, $prefix);
        try {
            return Validator::make($raw, $rules)->validate();
        } catch (ValidationException $error) {
            $errors = [];
            foreach ($error->errors() as $field => $messages) {
                $errors[$prefix.$field] = $messages;
            }
            throw ValidationException::withMessages($errors);
        }
    }

    /** @param array<array-key, mixed> $input
     * @param  list<string>  $fields
     */
    private static function allow(array $input, array $fields, string $prefix = ''): void
    {
        foreach (array_keys($input) as $field) {
            if (! in_array($field, $fields, true)) {
                throw ValidationException::withMessages([$prefix.$field => 'Trường không được hỗ trợ.']);
            }
        }
    }
}
