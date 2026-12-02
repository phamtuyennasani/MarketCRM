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

final readonly class SaleData
{
    /** @param list<array{product_id: string, total_qty: string, unit_price: string}> $groups */
    private function __construct(public string $siteId, public string $shiftId, public string $saleKind, public ?string $customerId,
        public ?string $code, public ?string $notes, public array $groups, public string $totalQty, public ?string $previewToken) {}

    /** @param array<string, mixed> $input */
    public static function from(array $input, bool $posting = false): self
    {
        self::allow($input, ['site_id', 'expected_shift_id', 'sale_kind', 'customer_id', 'code', 'notes', 'groups', ...($posting ? ['preview_token'] : [])]);
        $rules = [
            'site_id' => ['required', 'uuid', 'exists:sites,id'], 'expected_shift_id' => ['required', 'uuid'],
            'sale_kind' => ['required', Rule::in(['RETAIL', 'WHOLESALE'])],
            'customer_id' => [Rule::requiredIf(($input['sale_kind'] ?? null) === 'WHOLESALE'), 'nullable', 'uuid'],
            'code' => ['nullable', 'string', 'max:60', 'regex:/\A[A-Za-z0-9][A-Za-z0-9_-]*\z/D'],
            'notes' => ['nullable', 'string', 'max:5000'], 'groups' => ['required', 'array', 'list', 'min:1', 'max:100'],
        ];
        if ($posting) {
            $rules['preview_token'] = ['required', 'string', 'max:10000'];
        }
        $values = Validator::make($input, $rules)->validate();
        $groups = [];
        $total = Quantity::of('0');
        foreach ($values['groups'] as $index => $raw) {
            $prefix = 'groups.'.$index.'.';
            if (! is_array($raw)) {
                throw ValidationException::withMessages(['groups.'.$index => 'Dòng bán không hợp lệ.']);
            }
            self::allow($raw, ['product_id', 'total_qty', 'unit_price'], $prefix);
            try {
                $line = Validator::make($raw, ['product_id' => ['required', 'uuid'], 'total_qty' => ['required', 'string'], 'unit_price' => ['required', 'string']])->validate();
            } catch (ValidationException $error) {
                $errors = [];
                foreach ($error->errors() as $field => $messages) {
                    $errors[$prefix.$field] = $messages;
                }
                throw ValidationException::withMessages($errors);
            }
            try {
                $qty = Quantity::of($line['total_qty']);
                if (! $qty->isPositive()) {
                    throw new InvalidArgumentException;
                }
                $total = $total->plus($qty);
            } catch (InvalidArgumentException|OverflowException) {
                throw ValidationException::withMessages([$prefix.'total_qty' => 'Kg tịnh phải lớn hơn 0, tối đa 3 số lẻ và tổng trong giới hạn lưu.']);
            }
            try {
                $price = UnitPrice::of($line['unit_price']);
                if ($price->isNegative()) {
                    throw new InvalidArgumentException;
                }
            } catch (InvalidArgumentException|OverflowException) {
                throw ValidationException::withMessages([$prefix.'unit_price' => 'Giá bán phải từ 0 trở lên, dùng dấu chấm và tối đa 4 chữ số thập phân.']);
            }
            $groups[] = ['product_id' => $line['product_id'], 'total_qty' => $qty->toString(), 'unit_price' => $price->toString()];
        }

        return new self($values['site_id'], $values['expected_shift_id'], $values['sale_kind'], $values['customer_id'] ?? null,
            isset($values['code']) ? strtoupper($values['code']) : null, $values['notes'] ?? null, $groups, $total->toString(), $values['preview_token'] ?? null);
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return ['site_id' => $this->siteId, 'expected_shift_id' => $this->shiftId, 'sale_kind' => $this->saleKind,
            'customer_id' => $this->customerId, 'code' => $this->code, 'notes' => $this->notes, 'groups' => $this->groups];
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
