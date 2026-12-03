<?php

declare(strict_types=1);

namespace App\Modules\Cash\Data;

use App\Support\Decimal\Money;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OverflowException;

final class CashData
{
    /** @param array<string,mixed> $input
     * @return array{site_id:string,code:string,confirmed_amount:string,giver_id:string,receiver_id:string,evidence_note:string}
     */
    public static function source(array $input): array
    {
        self::keys($input, ['site_id', 'code', 'confirmed_amount', 'giver_id', 'receiver_id', 'evidence_note']);
        $data = Validator::make($input, [
            'site_id' => ['required', 'uuid'], 'code' => ['required', 'string', 'max:64', 'regex:/\A[A-Za-z0-9_-]+\z/D'],
            'confirmed_amount' => ['required', 'string'], 'giver_id' => ['required', 'uuid'], 'receiver_id' => ['required', 'uuid'],
            'evidence_note' => ['required', 'string', 'max:1000', 'regex:/\S/u'],
        ])->validate();
        $data['confirmed_amount'] = self::money($data['confirmed_amount'], 'confirmed_amount', true);
        $data['evidence_note'] = trim($data['evidence_note']);

        return ['site_id' => $data['site_id'], 'code' => $data['code'], 'confirmed_amount' => $data['confirmed_amount'],
            'giver_id' => $data['giver_id'], 'receiver_id' => $data['receiver_id'], 'evidence_note' => $data['evidence_note']];
    }

    /** @param array<string,mixed> $input
     * @return array{opening_amount:string,cash_source_ids:list<string>}
     */
    public static function opening(array $input): array
    {
        self::keys($input, ['opening_amount', 'cash_source_ids']);
        $data = Validator::make($input, [
            'opening_amount' => ['required', 'string'], 'cash_source_ids' => ['present', 'array', 'list', 'max:100'],
            'cash_source_ids.*' => ['required', 'uuid', 'distinct:strict'],
        ])->validate();
        $data['opening_amount'] = self::money($data['opening_amount'], 'opening_amount');
        sort($data['cash_source_ids'], SORT_STRING);
        if (($data['cash_source_ids'] === []) !== ($data['opening_amount'] === '0')) {
            throw ValidationException::withMessages(['cash_source_ids' => 'Quỹ dương phải chọn nguồn đã xác nhận; quỹ0 phải xác nhận đếm0 không chọn nguồn cũ.']);
        }

        return $data;
    }

    /** @param array<string,mixed> $input
     * @return array{site_id:string,shift_id:string,cash_session_id:string,version:int,cash_source_id:string}
     */
    public static function funding(array $input): array
    {
        self::keys($input, ['site_id', 'shift_id', 'cash_session_id', 'version', 'cash_source_id']);

        $data = Validator::make($input, [
            'site_id' => ['required', 'uuid'], 'shift_id' => ['required', 'uuid'], 'cash_session_id' => ['required', 'uuid'],
            'version' => ['required', 'integer', 'min:1', 'max:4294967295'], 'cash_source_id' => ['required', 'uuid'],
        ])->validate();

        return ['site_id' => $data['site_id'], 'shift_id' => $data['shift_id'], 'cash_session_id' => $data['cash_session_id'],
            'version' => (int) $data['version'], 'cash_source_id' => $data['cash_source_id']];
    }

    public static function money(mixed $input, string $field, bool $positive = false): string
    {
        try {
            $money = Money::of($input);
            if ($money->isNegative() || ($positive && ! $money->isPositive())) {
                throw new InvalidArgumentException;
            }

            return $money->toString();
        } catch (InvalidArgumentException|OverflowException) {
            throw ValidationException::withMessages([$field => $positive ? 'Số tiền phải là chuỗi số nguyên dương trong giới hạn lưu.' : 'Số tiền phải là chuỗi số nguyên không âm trong giới hạn lưu.']);
        }
    }

    /** @param array<string,mixed> $input
     * @param  list<string>  $allowed
     */
    private static function keys(array $input, array $allowed): void
    {
        if (array_diff(array_keys($input), $allowed) !== []) {
            throw ValidationException::withMessages(['input' => 'Dữ liệu chứa trường không được hỗ trợ.']);
        }
    }
}
