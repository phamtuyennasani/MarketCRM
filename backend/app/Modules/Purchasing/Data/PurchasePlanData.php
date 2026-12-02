<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Data;

use App\Support\Decimal\Quantity;
use App\Support\Decimal\UnitPrice;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OverflowException;

final readonly class PurchasePlanData
{
    /** @param list<array<string, mixed>> $lines */
    private function __construct(public string $siteId, public string $code, public string $supplierId, public string $expectedDate, public ?string $notes, public array $lines, public ?int $version) {}

    /** @param array<string, mixed> $input */
    public static function from(array $input, bool $creating): self
    {
        self::allow($input, ['site_id', 'code', 'supplier_id', 'expected_date', 'notes', 'lines', 'version']);
        $values = Validator::make($input, [
            'site_id' => ['required', 'uuid', 'exists:sites,id'],
            'code' => ['required', 'string', 'max:60', 'regex:/\A[A-Za-z0-9][A-Za-z0-9_-]*\z/D'],
            'supplier_id' => ['required', 'uuid', 'exists:suppliers,id'],
            'expected_date' => self::dateRules(), 'notes' => ['nullable', 'string', 'max:5000'],
            'lines' => ['required', 'array', 'list', 'min:1', 'max:200'],
            'version' => [$creating ? 'prohibited' : 'required', 'integer', 'min:1'],
        ])->validate();
        $version = $creating ? null : self::version($values['version']);
        $lines = [];
        $products = [];
        $total = Quantity::of('0');
        foreach ($values['lines'] as $index => $raw) {
            $prefix = 'lines.'.$index.'.';
            if (! is_array($raw)) {
                throw ValidationException::withMessages(['lines.'.$index => 'Dòng dự kiến không hợp lệ.']);
            }
            self::allow($raw, ['product_id', 'planned_qty', 'expected_date', 'optional_expected_cost', 'proposed_sale_price', 'notes'], $prefix);
            try {
                $line = Validator::make($raw, [
                    'product_id' => ['required', 'uuid', 'exists:products,id'],
                    'planned_qty' => ['required', 'string'],
                    'expected_date' => ['sometimes', ...self::dateRules()],
                    'optional_expected_cost' => ['nullable', 'string'], 'proposed_sale_price' => ['nullable', 'string'],
                    'notes' => ['nullable', 'string', 'max:2000'],
                ])->validate();
            } catch (ValidationException $error) {
                $errors = [];
                foreach ($error->errors() as $field => $messages) {
                    $errors[$prefix.$field] = $messages;
                }
                throw ValidationException::withMessages($errors);
            }
            if (isset($products[$line['product_id']])) {
                throw ValidationException::withMessages([$prefix.'product_id' => 'Mỗi sản phẩm chỉ có một dòng trên phiếu.']);
            }
            $products[$line['product_id']] = true;
            try {
                $qty = Quantity::of($line['planned_qty']);
                if (! $qty->isPositive()) {
                    throw new InvalidArgumentException;
                }
                $total = $total->plus($qty);
            } catch (InvalidArgumentException|OverflowException) {
                throw ValidationException::withMessages([$prefix.'planned_qty' => 'Số kg phải lớn hơn 0, tối đa 3 số lẻ và tổng trong giới hạn lưu.']);
            }
            $lines[] = ['product_id' => $line['product_id'], 'planned_qty' => $qty->toString(),
                'expected_date' => $line['expected_date'] ?? $values['expected_date'],
                'optional_expected_cost' => self::price($line['optional_expected_cost'] ?? null, $prefix.'optional_expected_cost'),
                'proposed_sale_price' => self::price($line['proposed_sale_price'] ?? null, $prefix.'proposed_sale_price'), 'notes' => $line['notes'] ?? null];
        }

        return new self($values['site_id'], strtoupper($values['code']), $values['supplier_id'], $values['expected_date'], $values['notes'] ?? null, $lines, $version);
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return ['site_id' => $this->siteId, 'code' => $this->code, 'supplier_id' => $this->supplierId, 'expected_date' => $this->expectedDate,
            'notes' => $this->notes, 'lines' => $this->lines, 'version' => $this->version];
    }

    public static function version(mixed $value): int
    {
        if ((! is_int($value) && (! is_string($value) || ! ctype_digit($value))) || (int) $value < 1 || (int) $value > 4294967295) {
            throw ValidationException::withMessages(['version' => 'Phiên bản phải là số nguyên dương trong giới hạn lưu.']);
        }

        return (int) $value;
    }

    /** @return list<string> */
    public static function dateRules(): array
    {
        return ['required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:9999-12-31'];
    }

    /** @param array<array-key, mixed> $input
     * @param  list<string>  $allowed
     */
    public static function allow(array $input, array $allowed, string $prefix = ''): void
    {
        foreach (array_keys($input) as $key) {
            if (! in_array($key, $allowed, true)) {
                throw ValidationException::withMessages([$prefix.$key => 'Trường dữ liệu không được hỗ trợ.']);
            }
        }
    }

    private static function price(mixed $value, string $field): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            $price = UnitPrice::of($value);
            if ($price->isNegative()) {
                throw new InvalidArgumentException;
            }

            return $price->toString();
        } catch (InvalidArgumentException|OverflowException) {
            throw ValidationException::withMessages([$field => 'Giá phải là chuỗi decimal không âm, tối đa 4 số lẻ và trong giới hạn lưu.']);
        }
    }
}
