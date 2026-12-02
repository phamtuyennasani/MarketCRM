<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Data;

use App\Support\Decimal\Quantity;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OverflowException;

final class TransferData
{
    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function draft(array $input, bool $updating = false): array
    {
        self::allow($input, ['source_site_id', 'destination_site_id', 'lines', 'notes', ...($updating ? ['version'] : [])]);
        $data = Validator::make($input, [
            'source_site_id' => ['required', 'uuid', 'exists:sites,id'],
            'destination_site_id' => ['required', 'uuid', 'different:source_site_id', 'exists:sites,id'],
            'lines' => ['required', 'array', 'list', 'min:1', 'max:300'],
            'lines.*' => ['required', 'array:lot_id,qty'], 'lines.*.lot_id' => ['required', 'uuid', 'distinct:strict'],
            'lines.*.qty' => ['required', 'string'], 'notes' => ['nullable', 'string', 'max:5000'],
            ...($updating ? ['version' => self::versionRule()] : []),
        ])->validate();
        $total = Quantity::of('0');
        foreach ($data['lines'] as $index => &$line) {
            $line['qty'] = self::quantity($line['qty'], 'lines.'.$index.'.qty', positive: true);
            $total = self::sum($total, $line['qty'], 'lines');
        }
        unset($line);
        $data['notes'] = self::text($data['notes'] ?? null);
        if ($updating) {
            $data['version'] = (int) $data['version'];
        }

        return $data;
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function command(array $input, string $kind, bool $posting = false): array
    {
        if (! in_array($kind, ['DISPATCH', 'RECEIPT', 'INSPECTION', 'WASTE', 'CANCEL'], true)) {
            throw new InvalidArgumentException('Unsupported transfer command.');
        }
        $fields = ['version'];
        $rules = ['version' => self::versionRule()];
        if ($kind !== 'CANCEL') {
            $fields[] = 'expected_shift_id';
            $rules['expected_shift_id'] = ['required', 'uuid'];
        }
        if (in_array($kind, ['CANCEL', 'INSPECTION'], true)) {
            $fields[] = 'reason';
            $rules['reason'] = ['required', 'string', 'max:2000'];
        }
        if ($kind === 'RECEIPT') {
            $fields = [...$fields, 'receipt_ref', 'inspection_completed', 'lines', 'notes'];
            $rules += ['receipt_ref' => ['required', 'string', 'regex:/\A[\x21-\x7e]{1,128}\z/D'],
                'inspection_completed' => ['required', 'boolean'], 'lines' => ['required', 'array', 'list', 'min:1', 'max:300'],
                'lines.*' => ['required', 'array:transfer_line_id,declared_qty,allocations,observed_location,reason'],
                'lines.*.transfer_line_id' => ['required', 'uuid', 'distinct:strict'], 'lines.*.declared_qty' => ['required', 'string'],
                'lines.*.allocations' => ['present', 'array', 'list', 'max:2'],
                'lines.*.allocations.*' => ['required', 'array:condition,qty'],
                'lines.*.allocations.*.condition' => ['required', Rule::in(['SELLABLE', 'HOLD'])],
                'lines.*.allocations.*.qty' => ['required', 'string'],
                'lines.*.observed_location' => ['nullable', 'string', 'max:500'], 'lines.*.reason' => ['nullable', 'string', 'max:2000'],
                'notes' => ['nullable', 'string', 'max:5000']];
        } elseif ($kind === 'WASTE') {
            $fields = [...$fields, 'responsibility_site_id', 'transfer_line_id', 'discrepancy_id', 'qty', 'reason_id', 'notes'];
            $rules += ['responsibility_site_id' => ['required', 'uuid'], 'transfer_line_id' => ['required', 'uuid'],
                'discrepancy_id' => ['required', 'uuid'], 'qty' => ['required', 'string'], 'reason_id' => ['required', 'uuid'],
                'notes' => ['nullable', 'string', 'max:5000']];
        }
        if ($posting && in_array($kind, ['DISPATCH', 'RECEIPT', 'WASTE'], true)) {
            $fields[] = 'preview_token';
            $rules['preview_token'] = ['required', 'string', 'max:10000'];
        }
        self::allow($input, $fields);
        $data = Validator::make($input, $rules)->validate();
        $data['version'] = (int) $data['version'];
        if (isset($data['reason']) && trim($data['reason']) === '') {
            throw ValidationException::withMessages(['reason' => 'Cần ghi rõ lý do.']);
        }
        if ($kind === 'RECEIPT') {
            if (! is_bool($data['inspection_completed'])) {
                throw ValidationException::withMessages(['inspection_completed' => 'Cần gửi giá trị boolean.']);
            }
            if ($data['inspection_completed'] && mb_strlen($data['notes'] ?? '') > 2000) {
                throw ValidationException::withMessages(['notes' => 'Mô tả báo kiểm xong dùng tối đa 2000 ký tự.']);
            }
            $declaredTotal = Quantity::of('0');
            $acceptedTotal = Quantity::of('0');
            foreach ($data['lines'] as $index => &$line) {
                $prefix = 'lines.'.$index.'.';
                $line['declared_qty'] = self::quantity($line['declared_qty'], $prefix.'declared_qty', positive: true);
                $declaredTotal = self::sum($declaredTotal, $line['declared_qty'], 'lines');
                $accepted = Quantity::of('0');
                $conditions = [];
                foreach ($line['allocations'] as $allocationIndex => &$allocation) {
                    if (isset($conditions[$allocation['condition']])) {
                        throw ValidationException::withMessages([$prefix.'allocations' => 'Mỗi tình trạng chỉ nhập một lần cho một dòng cân.']);
                    }
                    $conditions[$allocation['condition']] = true;
                    $allocation['qty'] = self::quantity($allocation['qty'], $prefix.'allocations.'.$allocationIndex.'.qty', positive: true);
                    $remainingDeclared = Quantity::of($line['declared_qty'])->minus($accepted);
                    if (Quantity::of($allocation['qty'])->compareTo($remainingDeclared) > 0) {
                        throw ValidationException::withMessages([$prefix.'allocations' => 'Lượng ghi nhận không được vượt số cân khai báo.']);
                    }
                    $accepted = self::sum($accepted, $allocation['qty'], $prefix.'allocations');
                }
                unset($allocation);
                usort($line['allocations'], fn (array $a, array $b): int => strcmp($a['condition'], $b['condition']));
                $acceptedTotal = self::sum($acceptedTotal, $accepted->toString(), 'lines');
                $line['observed_location'] = self::text($line['observed_location'] ?? null);
                $line['reason'] = self::text($line['reason'] ?? null);
                $hasExcess = Quantity::of($line['declared_qty'])->compareTo($accepted) > 0;
                if ($hasExcess && ($line['observed_location'] === null || $line['reason'] === null)) {
                    throw ValidationException::withMessages([$prefix.'observed_location' => 'Phần quan sát chưa ghi sổ cần vị trí giữ riêng và lý do.']);
                }
                if (! $hasExcess && $line['observed_location'] !== null) {
                    throw ValidationException::withMessages([$prefix.'observed_location' => 'Chỉ khai vị trí quan sát riêng khi còn phần chưa ghi sổ.']);
                }
            }
            unset($line);
        } elseif ($kind === 'WASTE') {
            $data['qty'] = self::quantity($data['qty'], 'qty', positive: true);
        }
        if (in_array($kind, ['RECEIPT', 'WASTE'], true)) {
            $data['notes'] = self::text($data['notes'] ?? null);
        }

        return $data;
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function previewPayload(array $data): array
    {
        unset($data['preview_token']);

        return $data;
    }

    /** @return list<string> */
    private static function versionRule(): array
    {
        return ['required', 'integer', 'min:1', 'max:4294967295'];
    }

    /** @param array<array-key, mixed> $input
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

    private static function quantity(string $value, string $field, bool $positive = false): string
    {
        try {
            $qty = Quantity::of($value);
            if ($qty->isNegative() || ($positive && ! $qty->isPositive())) {
                throw new InvalidArgumentException;
            }

            return $qty->toString();
        } catch (InvalidArgumentException|OverflowException) {
            throw ValidationException::withMessages([$field => 'Kg phải là chuỗi thập phân dương trong giới hạn lưu, tối đa 3 số lẻ.']);
        }
    }

    private static function sum(Quantity $total, string $qty, string $field): Quantity
    {
        try {
            return $total->plus(Quantity::of($qty));
        } catch (OverflowException) {
            throw ValidationException::withMessages([$field => 'Tổng kg vượt giới hạn lưu.']);
        }
    }

    private static function text(?string $value): ?string
    {
        return $value === null || trim($value) === '' ? null : trim($value);
    }
}
