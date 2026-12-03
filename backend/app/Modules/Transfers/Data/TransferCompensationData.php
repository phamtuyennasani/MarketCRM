<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Data;

use App\Support\Decimal\Quantity;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OverflowException;

final class TransferCompensationData
{
    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function command(array $input, string $kind): array
    {
        $rules = ['site_id' => ['required', 'uuid', 'exists:sites,id'], 'version' => ['required', 'integer', 'min:1', 'max:4294967295']];
        $rules += match ($kind) {
            'CREATE' => ['code' => ['required', 'string', 'regex:/\\A[\\x21-\\x7e]{1,64}\\z/D'], 'discrepancy_id' => ['required', 'uuid'],
                'qty' => ['required', 'string'], 'mode' => ['required', Rule::in(['AVAILABLE_STOCK', 'COUNT_CORRECTION'])],
                'correction_of_line_id' => ['nullable', 'uuid'], 'receipt_condition' => ['required', Rule::in(['SELLABLE', 'HOLD'])],
                'reason' => ['required', 'string', 'max:2000', 'regex:/\\S/u']],
            'CONFIRM' => ['basis_fingerprint' => ['required', 'string', 'regex:/\\A[a-f0-9]{64}\\z/D'],
                'proof_note' => ['required', 'string', 'max:2000', 'regex:/\\S/u']],
            'PREVIEW' => [],
            'RESOLVE' => ['preview_token' => ['required', 'string', 'max:30000']],
            'CANCEL' => ['reason' => ['required', 'string', 'max:2000', 'regex:/\\S/u']],
            default => throw new InvalidArgumentException('Unsupported compensation command.'),
        };
        foreach (array_keys($input) as $key) {
            if (! array_key_exists($key, $rules)) {
                throw ValidationException::withMessages([$key => 'Trường không thuộc hồ sơ bù sai số.']);
            }
        }
        $data = Validator::make($input, $rules)->validate();
        $data['version'] = (int) $data['version'];
        if ($kind === 'CREATE') {
            $data['correction_of_line_id'] ??= null;
            if (($data['mode'] === 'COUNT_CORRECTION') !== ($data['correction_of_line_id'] !== null)) {
                throw ValidationException::withMessages(['correction_of_line_id' => 'Chỉ chế độ bù kiểm kê mới cần đúng dòng điều chỉnh gốc.']);
            }
            try {
                $quantity = Quantity::of($data['qty']);
                if (! $quantity->isPositive()) {
                    throw new InvalidArgumentException;
                }
                $data['qty'] = $quantity->toString();
            } catch (InvalidArgumentException|OverflowException) {
                throw ValidationException::withMessages(['qty' => 'Kg phải là chuỗi thập phân dương trong giới hạn lưu, tối đa 3 số lẻ.']);
            }
        }

        return $data;
    }
}
