<?php

declare(strict_types=1);

namespace App\Modules\Payments\Data;

use App\Support\Decimal\Money;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OverflowException;

final readonly class DebtCollectionData
{
    private function __construct(public string $siteId, public string $shiftId, public string $customerId,
        public string $amountTendered, public ?string $code, public ?string $notes, public ?string $previewToken) {}

    /** @param array<string,mixed> $input */
    public static function from(array $input, bool $posting = false): self
    {
        $allowed = ['site_id', 'expected_shift_id', 'customer_id', 'amount_tendered', 'code', 'notes', ...($posting ? ['preview_token'] : [])];
        if (array_diff(array_keys($input), $allowed) !== []) {
            throw ValidationException::withMessages(['input' => 'Dữ liệu chứa trường không được hỗ trợ; phiên quỹ và tài khoản do máy chủ chọn.']);
        }
        foreach (['code', 'notes'] as $field) {
            if (isset($input[$field]) && is_string($input[$field])) {
                $input[$field] = trim($input[$field]);
                if ($input[$field] === '') {
                    $input[$field] = null;
                }
            }
        }
        $values = Validator::make($input, [
            'site_id' => ['required', 'uuid'], 'expected_shift_id' => ['required', 'uuid'], 'customer_id' => ['required', 'uuid'],
            'amount_tendered' => ['required', 'string', 'regex:/\A(?:0|[1-9][0-9]{0,19})\z/D'],
            'code' => ['nullable', 'string', 'max:64', 'regex:/\A[\x20-\x7e]{1,64}\z/D'],
            'notes' => ['nullable', 'string', 'max:1000'],
            ...($posting ? ['preview_token' => ['nullable', 'string', 'max:8192']] : []),
        ])->validate();
        try {
            $amount = Money::of($values['amount_tendered']);
            if ($amount->isNegative()) {
                throw new InvalidArgumentException;
            }
        } catch (InvalidArgumentException|OverflowException) {
            throw ValidationException::withMessages(['amount_tendered' => 'Tiền khách đưa phải là chuỗi số nguyên không âm, tối đa20chữ số.']);
        }

        $token = $posting ? ($values['preview_token'] ?? null) : null;

        return new self($values['site_id'], $values['expected_shift_id'], $values['customer_id'], $amount->toString(),
            $values['code'] ?? null, $values['notes'] ?? null, $token === '' ? null : $token);
    }

    /** The token is separately included by CommandRunner; preview/post share this canonical input.
     * @return array{site_id:string,expected_shift_id:string,customer_id:string,amount_tendered:string,code:?string,notes:?string}
     */
    public function payload(): array
    {
        return ['site_id' => $this->siteId, 'expected_shift_id' => $this->shiftId, 'customer_id' => $this->customerId,
            'amount_tendered' => $this->amountTendered, 'code' => $this->code, 'notes' => $this->notes];
    }
}
