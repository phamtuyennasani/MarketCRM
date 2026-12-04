<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Data;

use App\Support\Decimal\Quantity;
use App\Support\Decimal\UnitPrice;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OverflowException;

final readonly class ReceiveGoodsData
{
    /** @param list<array<string, mixed>> $lines
     * @param  list<string>  $attachmentIds
     */
    private function __construct(public string $siteId, public string $shiftId, public int $version, public ?string $code, public ?string $deliveryRef, public ?string $notes, public array $lines, public array $attachmentIds, public string $totalQty) {}

    /** @param array<string, mixed> $input */
    public static function from(array $input): self
    {
        PurchasePlanData::allow($input, ['site_id', 'expected_shift_id', 'version', 'code', 'delivery_ref', 'notes', 'attachment_ids', 'lines']);
        $values = Validator::make($input, [
            'site_id' => ['required', 'uuid', 'exists:sites,id'], 'expected_shift_id' => ['required', 'uuid'],
            'version' => ['required', 'integer', 'min:1'],
            'code' => ['nullable', 'string', 'max:60', 'regex:/\A[A-Za-z0-9][A-Za-z0-9_-]*\z/D'],
            'delivery_ref' => ['nullable', 'string', 'max:120', 'regex:/\A[\x21-\x7e]{1,120}\z/D'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'attachment_ids' => ['sometimes', 'array', 'list', 'max:10'], 'attachment_ids.*' => ['required', 'uuid', 'distinct:strict'],
            'lines' => ['required', 'array', 'list', 'min:1', 'max:200'],
        ])->validate();
        $lines = [];
        $seen = [];
        $total = Quantity::of('0');
        foreach ($values['lines'] as $index => $raw) {
            $prefix = 'lines.'.$index.'.';
            if (! is_array($raw)) {
                throw ValidationException::withMessages(['lines.'.$index => 'Dòng thực nhận không hợp lệ.']);
            }
            PurchasePlanData::allow($raw, ['purchase_plan_line_id', 'accepted_qty', 'condition', 'discrepancy_note', 'unit_cost'], $prefix);
            try {
                $line = Validator::make($raw, [
                    'purchase_plan_line_id' => ['required', 'uuid'], 'accepted_qty' => ['required', 'string'],
                    'condition' => ['sometimes', Rule::in(['SELLABLE', 'HOLD'])],
                    'discrepancy_note' => ['nullable', 'string', 'max:1000'], 'unit_cost' => ['nullable', 'string'],
                ])->validate();
            } catch (ValidationException $error) {
                $errors = [];
                foreach ($error->errors() as $field => $messages) {
                    $errors[$prefix.$field] = $messages;
                }
                throw ValidationException::withMessages($errors);
            }
            if (isset($seen[$line['purchase_plan_line_id']])) {
                throw ValidationException::withMessages([$prefix.'purchase_plan_line_id' => 'Mỗi dòng dự kiến chỉ được nhận một lần trong một phiếu thực nhận.']);
            }
            $seen[$line['purchase_plan_line_id']] = true;
            try {
                $qty = Quantity::of($line['accepted_qty']);
                if (! $qty->isPositive()) {
                    throw new InvalidArgumentException;
                }
                $total = $total->plus($qty);
            } catch (InvalidArgumentException|OverflowException) {
                throw ValidationException::withMessages([$prefix.'accepted_qty' => 'Số kg thực nhận phải lớn hơn 0, tối đa 3 số lẻ và tổng trong giới hạn lưu.']);
            }
            $cost = null;
            if (isset($line['unit_cost']) && $line['unit_cost'] !== '') {
                try {
                    $price = UnitPrice::of($line['unit_cost']);
                    if ($price->isNegative()) {
                        throw new InvalidArgumentException;
                    }
                    $cost = $price->toString();
                } catch (InvalidArgumentException|OverflowException) {
                    throw ValidationException::withMessages([$prefix.'unit_cost' => 'Giá xác nhận phải là chuỗi decimal không âm, tối đa 4 số lẻ.']);
                }
            }
            $note = trim($line['discrepancy_note'] ?? '');
            $lines[] = ['purchase_plan_line_id' => $line['purchase_plan_line_id'], 'accepted_qty' => $qty->toString(),
                'condition' => $line['condition'] ?? 'SELLABLE', 'discrepancy_note' => $note === '' ? null : $note, 'unit_cost' => $cost];
        }
        $attachments = $values['attachment_ids'] ?? [];
        sort($attachments, SORT_STRING);

        return new self($values['site_id'], $values['expected_shift_id'], PurchasePlanData::version($values['version']),
            isset($values['code']) ? strtoupper($values['code']) : null, $values['delivery_ref'] ?? null, $values['notes'] ?? null, $lines, $attachments, $total->toString());
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return ['site_id' => $this->siteId, 'expected_shift_id' => $this->shiftId, 'version' => $this->version, 'code' => $this->code,
            'delivery_ref' => $this->deliveryRef, 'notes' => $this->notes, 'lines' => $this->lines, 'attachment_ids' => $this->attachmentIds, 'total_qty' => $this->totalQty];
    }
}
