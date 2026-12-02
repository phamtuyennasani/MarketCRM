<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Data;

use App\Support\Decimal\Quantity;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OverflowException;

final readonly class StockMutationData
{
    /** @param list<array{lot_id:string,qty:string,condition:?string,reason_id:?string,notes:?string}> $lines
     * @param  list<string>  $attachmentIds
     */
    private function __construct(public string $siteId, public string $shiftId, public ?string $code, public ?string $notes,
        public array $attachmentIds, public array $lines, public string $totalQty, public ?string $fromCondition,
        public ?string $toCondition, public ?string $reason) {}

    /** @param array<string, mixed> $input */
    public static function conditionChange(array $input): self
    {
        return self::from($input, true);
    }

    /** @param array<string, mixed> $input */
    public static function waste(array $input): self
    {
        return self::from($input, false);
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $base = ['site_id' => $this->siteId, 'expected_shift_id' => $this->shiftId, 'code' => $this->code,
            'notes' => $this->notes, 'attachment_ids' => $this->attachmentIds, 'lines' => $this->lines];

        return $this->fromCondition === null ? $base : [...$base, 'from_condition' => $this->fromCondition, 'to_condition' => $this->toCondition, 'reason' => $this->reason];
    }

    /** @param array<string, mixed> $input */
    private static function from(array $input, bool $conditionChange): self
    {
        $fields = ['site_id', 'expected_shift_id', 'code', 'notes', 'attachment_ids', 'lines'];
        if ($conditionChange) {
            $fields = [...$fields, 'from_condition', 'to_condition', 'reason'];
        }
        foreach (array_keys($input) as $key) {
            if (! in_array($key, $fields, true)) {
                throw ValidationException::withMessages([$key => 'Trường dữ liệu không được hỗ trợ.']);
            }
        }
        $values = Validator::make($input, [
            'site_id' => ['required', 'uuid', 'exists:sites,id'], 'expected_shift_id' => ['required', 'uuid'],
            'code' => ['nullable', 'string', 'max:60', 'regex:/\A[A-Za-z0-9][A-Za-z0-9_-]*\z/D'],
            'notes' => ['nullable', 'string', 'max:5000'], 'attachment_ids' => ['sometimes', 'array', 'list', 'max:10'],
            'attachment_ids.*' => ['required', 'uuid', 'distinct:strict'],
            'lines' => ['required', 'array', 'list', 'min:1', 'max:200'],
            'lines.*' => ['required', $conditionChange ? 'array:lot_id,qty,notes' : 'array:lot_id,condition,qty,reason_id,notes'],
            'lines.*.lot_id' => ['required', 'uuid'], 'lines.*.qty' => ['required', 'string'], 'lines.*.notes' => ['nullable', 'string', 'max:5000'],
            ...($conditionChange ? [
                'from_condition' => ['required', Rule::in(['SELLABLE', 'HOLD'])],
                'to_condition' => ['required', Rule::in(['SELLABLE', 'HOLD']), 'different:from_condition'],
                'reason' => ['required', 'string', 'max:1000'],
            ] : ['lines.*.condition' => ['required', Rule::in(['SELLABLE', 'HOLD'])],
                'lines.*.reason_id' => ['required', 'uuid'], 'lines.*.notes' => ['nullable', 'string', 'max:5000']]),
        ])->validate();
        $total = Quantity::of('0');
        $lines = [];
        $seen = [];
        foreach ($values['lines'] as $index => $raw) {
            $field = 'lines.'.$index;
            try {
                $qty = Quantity::of($raw['qty']);
                if (! $qty->isPositive()) {
                    throw new InvalidArgumentException;
                }
                $total = $total->plus($qty);
            } catch (InvalidArgumentException|OverflowException) {
                throw ValidationException::withMessages([$field.'.qty' => 'Số kg phải là chuỗi thập phân dương, tối đa 3 chữ số lẻ và trong giới hạn lưu.']);
            }
            $identity = $raw['lot_id'].'|'.($conditionChange ? '' : $raw['condition']);
            if (isset($seen[$identity])) {
                throw ValidationException::withMessages([$field.'.lot_id' => 'Không lặp cùng lô và tình trạng trong chứng từ.']);
            }
            $seen[$identity] = true;
            $lines[] = ['lot_id' => $raw['lot_id'], 'qty' => $qty->toString(), 'condition' => $conditionChange ? null : $raw['condition'], 'reason_id' => $conditionChange ? null : $raw['reason_id'], 'notes' => self::text($raw['notes'] ?? null)];
        }
        $reason = $conditionChange ? self::text($values['reason']) : null;
        if ($conditionChange && $reason === null) {
            throw ValidationException::withMessages(['reason' => 'Cần lý do chuyển tình trạng hàng.']);
        }

        return new self($values['site_id'], $values['expected_shift_id'], $values['code'] ?? null, self::text($values['notes'] ?? null),
            $values['attachment_ids'] ?? [], $lines, $total->toString(), $values['from_condition'] ?? null, $values['to_condition'] ?? null, $reason);
    }

    private static function text(?string $value): ?string
    {
        return $value === null || trim($value) === '' ? null : trim($value);
    }
}
