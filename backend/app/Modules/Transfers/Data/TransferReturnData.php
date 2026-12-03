<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Data;

use App\Support\Decimal\Quantity;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OverflowException;

final class TransferReturnData
{
    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function command(array $input, string $kind): array
    {
        $rules = ['version' => ['required', 'integer', 'min:1', 'max:4294967295'], 'expected_shift_id' => ['required', 'uuid']];
        $rules += match ($kind) {
            'CREATE' => ['type' => ['required', Rule::in(['RETURN_TO_SOURCE'])], 'code' => ['required', 'string', 'regex:/\\A[\\x21-\\x7e]{1,64}\\z/D'],
                'transfer_line_id' => ['required', 'uuid'], 'discrepancy_id' => ['required', 'uuid'], 'qty' => ['required', 'string'],
                'handed_over_by' => ['required', 'string', 'max:255', 'regex:/\\S/u'], 'reason' => ['required', 'string', 'max:2000', 'regex:/\\S/u']],
            'RECEIVE' => ['resolution_version' => ['required', 'integer', 'min:1', 'max:4294967295'],
                'receipt_ref' => ['required', 'string', 'regex:/\\A[\\x21-\\x7e]{1,128}\\z/D'], 'qty' => ['required', 'string'],
                'condition' => ['required', Rule::in(['SELLABLE', 'HOLD'])], 'notes' => ['nullable', 'string', 'max:5000']],
            'CONFIRM' => ['resolution_version' => ['required', 'integer', 'min:1', 'max:4294967295'],
                'proof_note' => ['required', 'string', 'max:2000', 'regex:/\\S/u']],
            'CLOSE' => ['resolution_version' => ['required', 'integer', 'min:1', 'max:4294967295'], 'confirmation_id' => ['required', 'uuid'],
                'reason' => ['required', 'string', 'max:2000', 'regex:/\\S/u']],
            default => throw new InvalidArgumentException('Unsupported transfer return operation.'),
        };
        foreach (array_keys($input) as $field) {
            if (! array_key_exists($field, $rules)) {
                throw ValidationException::withMessages([$field => 'Trường không thuộc nghiệp vụ trả nguồn.']);
            }
        }
        $data = Validator::make($input, $rules)->validate();
        $data['version'] = (int) $data['version'];
        if (isset($data['resolution_version'])) {
            $data['resolution_version'] = (int) $data['resolution_version'];
        }
        if (isset($data['qty'])) {
            try {
                $qty = Quantity::of($data['qty']);
                if (! $qty->isPositive()) {
                    throw new InvalidArgumentException;
                }
                $data['qty'] = $qty->toString();
            } catch (InvalidArgumentException|OverflowException) {
                throw ValidationException::withMessages(['qty' => 'Kg phải là chuỗi thập phân dương, tối đa 3 số lẻ và trong giới hạn lưu.']);
            }
        }
        if ($kind === 'RECEIVE') {
            $data['notes'] = isset($data['notes']) && trim($data['notes']) !== '' ? trim($data['notes']) : null;
        }

        return $data;
    }
}
