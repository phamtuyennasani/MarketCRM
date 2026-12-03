<?php

namespace App\Modules\Receivables;

use App\Support\Decimal\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OverflowException;

final class ReceivableData
{
    /**
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    public static function opening(array $input): array
    {
        $data = self::validate($input, [
            'customer_id' => ['required', 'uuid'], 'site_id' => ['required', 'uuid'], 'version' => ['required', 'integer', 'min:0'],
            'cutover_batch_id' => ['required', 'uuid'], 'batch_version' => ['required', 'integer', 'min:1'],
            'cutoff_at' => ['required', 'string', 'date', 'regex:/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?Z\z/D'],
            'legacy_basis_fingerprint' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/D'],
            'opening_amount' => ['required', 'string'], 'code' => ['required', 'string', 'max:64', 'regex:/\A[A-Za-z0-9_-]+\z/D'],
            'source_note' => ['required', 'string', 'max:1000'],
        ]);
        $amount = self::money($data['opening_amount'], 'opening_amount');
        if ($amount->isNegative()) {
            throw ValidationException::withMessages(['opening_amount' => 'Nợ đầu không được âm.']);
        }
        $data['opening_amount'] = $amount->toString();
        $data['cutoff_at'] = CarbonImmutable::parse($data['cutoff_at'])->utc()->format('Y-m-d\TH:i:s.u\Z');
        $data['version'] = (int) $data['version'];
        $data['batch_version'] = (int) $data['batch_version'];

        return $data;
    }

    /**
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    public static function adjustment(array $input): array
    {
        $data = self::validate($input, [
            'account_id' => ['required', 'uuid'], 'site_id' => ['required', 'uuid'], 'version' => ['required', 'integer', 'min:1'],
            'expected_shift_id' => ['required', 'uuid'], 'code' => ['required', 'string', 'max:64', 'regex:/\A[A-Za-z0-9_-]+\z/D'],
            'signed_amount' => ['required', 'string'], 'reason' => ['required', 'string', 'max:500'], 'source_reference' => ['required', 'string', 'max:1000'],
        ]);
        $amount = self::money($data['signed_amount'], 'signed_amount');
        if ($amount->isZero()) {
            throw ValidationException::withMessages(['signed_amount' => 'Điều chỉnh phải khác 0.']);
        }
        $data['signed_amount'] = $amount->toString();
        $data['version'] = (int) $data['version'];

        return $data;
    }

    public static function money(mixed $input, string $field): Money
    {
        try {
            return Money::of($input);
        } catch (InvalidArgumentException|OverflowException) {
            throw ValidationException::withMessages([$field => 'Tiền phải là chuỗi số nguyên trong giới hạn 20 chữ số.']);
        }
    }

    /**
     * @param  array<string,mixed>  $input
     * @param  array<string,list<mixed>>  $rules
     * @return array<string,mixed>
     */
    private static function validate(array $input, array $rules): array
    {
        if (array_diff(array_keys($input), array_keys($rules)) !== []) {
            throw ValidationException::withMessages(['input' => 'Có trường dữ liệu không được hỗ trợ.']);
        }
        foreach (['source_note', 'reason', 'source_reference'] as $key) {
            if (isset($input[$key]) && is_string($input[$key])) {
                $input[$key] = trim($input[$key]);
            }
        }
        foreach (['version', 'batch_version'] as $key) {
            if (array_key_exists($key, $input) && ! is_int($input[$key]) && (! is_string($input[$key]) || ! ctype_digit($input[$key]))) {
                throw ValidationException::withMessages([$key => 'Phiên bản phải là số nguyên.']);
            }
        }

        return Validator::make($input, $rules)->validate();
    }
}
