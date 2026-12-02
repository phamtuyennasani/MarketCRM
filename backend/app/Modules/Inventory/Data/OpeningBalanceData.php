<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Data;

use App\Support\Clock\Clock;
use App\Support\Decimal\Quantity;
use App\Support\Decimal\UnitPrice;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OverflowException;
use Throwable;

final readonly class OpeningBalanceData
{
    /** @param list<array<string, mixed>> $lines */
    private function __construct(
        public string $siteId,
        public string $code,
        public string $openingAt,
        public array $lines,
        public string $totalQty,
        public ?string $countedTotalQty,
        public bool $countConfirmed,
        public ?string $notes,
        public ?int $version,
    ) {}

    /** @param array<string, mixed> $input */
    public static function from(array $input, bool $creating, Clock $clock): self
    {
        self::allowFields($input, ['site_id', 'code', 'opening_at', 'lines', 'counted_total_qty', 'count_confirmed', 'notes', 'version']);
        $values = Validator::make($input, [
            'site_id' => ['required', 'uuid', 'exists:sites,id'],
            'code' => ['required', 'string', 'max:60', 'regex:/\A[A-Za-z0-9][A-Za-z0-9_-]*\z/D'],
            'opening_at' => ['required', 'string'],
            'lines' => ['present', 'array', 'max:200'],
            'counted_total_qty' => ['nullable', 'string'],
            'count_confirmed' => ['required', 'boolean'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'version' => [$creating ? 'prohibited' : 'required', 'integer', 'min:1'],
        ])->validate();
        if (! $creating && ! is_int($values['version']) && (! is_string($values['version']) || ! ctype_digit($values['version']))) {
            throw ValidationException::withMessages(['version' => 'Phiên bản phải là số nguyên.']);
        }
        if (! array_is_list($values['lines'])) {
            throw ValidationException::withMessages(['lines' => 'Các dòng tồn đầu phải là danh sách liên tiếp.']);
        }
        $opening = self::instant($values['opening_at'], 'opening_at');
        if ($opening > $clock->now()) {
            throw ValidationException::withMessages(['opening_at' => 'Mốc tồn đầu không được ở tương lai.']);
        }
        $total = Quantity::of('0');
        $lines = [];
        $seen = [];
        $lotDefinitions = [];
        foreach ($values['lines'] as $index => $raw) {
            $field = 'lines.'.$index;
            if (! is_array($raw)) {
                throw ValidationException::withMessages([$field => 'Dòng tồn đầu không hợp lệ.']);
            }
            $shared = isset($raw['lot_id']) && $raw['lot_id'] !== '';
            self::allowFields($raw, $shared
                ? ['lot_id', 'condition', 'qty', 'notes']
                : ['lot_id', 'lot_code', 'product_id', 'supplier_id', 'origin_received_at', 'fifo_at', 'fifo_estimation_reason', 'unit_cost', 'cost_due_date', 'condition', 'qty', 'notes'], $field.'.');
            try {
                $line = Validator::make($raw, [
                    'lot_id' => ['nullable', 'uuid', 'exists:lots,id'],
                    'lot_code' => [$shared ? 'prohibited' : 'required', 'string', 'max:80', 'regex:/\A[A-Za-z0-9][A-Za-z0-9_-]*\z/D'],
                    'product_id' => [$shared ? 'prohibited' : 'required', 'uuid', 'exists:products,id'],
                    'supplier_id' => ['nullable', 'uuid', 'exists:suppliers,id'],
                    'origin_received_at' => ['nullable', 'string'],
                    'fifo_at' => ['nullable', 'string'],
                    'fifo_estimation_reason' => ['nullable', 'string', 'max:500'],
                    'unit_cost' => ['nullable', 'string'],
                    'cost_due_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:9999-12-31'],
                    'condition' => ['required', Rule::in(['SELLABLE', 'HOLD'])],
                    'qty' => ['required', 'string'],
                    'notes' => ['nullable', 'string', 'max:2000'],
                ])->validate();
            } catch (ValidationException $exception) {
                $errors = [];
                foreach ($exception->errors() as $key => $messages) {
                    $errors[$field.'.'.$key] = $messages;
                }
                throw ValidationException::withMessages($errors);
            }
            $qty = self::quantity($line['qty'], $field.'.qty');
            if (! $qty->isPositive()) {
                throw ValidationException::withMessages([$field.'.qty' => 'Số kg trên dòng phải lớn hơn 0. Tồn bằng 0 dùng chứng từ không có dòng.']);
            }
            $normalized = ['lot_id' => $line['lot_id'] ?? null, 'condition' => $line['condition'], 'qty' => $qty->toString(), 'notes' => $line['notes'] ?? null];
            $lotIdentity = $line['lot_id'] ?? '';
            if (! $shared) {
                $origin = isset($line['origin_received_at']) ? self::instant($line['origin_received_at'], $field.'.origin_received_at') : null;
                $fifo = isset($line['fifo_at']) ? self::instant($line['fifo_at'], $field.'.fifo_at') : ($origin ?? $opening);
                if (($origin !== null && $origin > $opening) || $fifo > $opening || ($origin !== null && $fifo != $origin)) {
                    throw ValidationException::withMessages([$field.'.fifo_at' => 'Ngày FIFO phải bằng ngày nhận gốc khi đã biết và không muộn hơn mốc tồn đầu.']);
                }
                $reason = trim($line['fifo_estimation_reason'] ?? '');
                if ($origin === null && $reason === '') {
                    throw ValidationException::withMessages([$field.'.fifo_estimation_reason' => 'Cần xác nhận lý do dùng mốc FIFO ước tính khi chưa biết ngày nhận gốc.']);
                }
                $cost = $line['unit_cost'] ?? null;
                if ($cost !== null && $cost !== '') {
                    try {
                        $price = UnitPrice::of($cost);
                        if ($price->isNegative()) {
                            throw new InvalidArgumentException;
                        }
                        $cost = $price->toString();
                    } catch (InvalidArgumentException|OverflowException) {
                        throw ValidationException::withMessages([$field.'.unit_cost' => 'Giá phải là chuỗi decimal không âm, tối đa 4 chữ số thập phân và trong giới hạn lưu.']);
                    }
                } else {
                    $cost = null;
                }
                $definition = ['lot_code' => strtoupper($line['lot_code']), 'product_id' => $line['product_id'], 'supplier_id' => $line['supplier_id'] ?? null,
                    'origin_received_at' => $origin?->format('Y-m-d\TH:i:s.u\Z'), 'fifo_at' => $fifo->format('Y-m-d\TH:i:s.u\Z'),
                    'fifo_date_estimated' => $origin === null, 'fifo_estimation_reason' => $origin === null ? $reason : null,
                    'unit_cost' => $cost, 'cost_due_date' => $line['cost_due_date'] ?? null];
                if (isset($lotDefinitions[$definition['lot_code']]) && $lotDefinitions[$definition['lot_code']] !== $definition) {
                    throw ValidationException::withMessages([$field.'.lot_code' => 'Các dòng dùng chung mã lô phải có cùng sản phẩm, nguồn, FIFO và giá.']);
                }
                $lotDefinitions[$definition['lot_code']] = $definition;
                $lotIdentity = 'NEW:'.$definition['lot_code'];
                $normalized += $definition;
            }
            $identity = $lotIdentity.':'.$line['condition'];
            if (isset($seen[$identity])) {
                throw ValidationException::withMessages([$field.'.condition' => 'Một lô và tình trạng hàng chỉ được nhập một dòng.']);
            }
            $seen[$identity] = true;
            try {
                $total = $total->plus($qty);
            } catch (OverflowException) {
                throw ValidationException::withMessages(['lines' => 'Tổng số kg vượt giới hạn lưu.']);
            }
            $lines[] = $normalized;
        }
        $counted = isset($values['counted_total_qty']) && $values['counted_total_qty'] !== ''
            ? self::quantity($values['counted_total_qty'], 'counted_total_qty') : null;
        if ($counted?->isNegative()) {
            throw ValidationException::withMessages(['counted_total_qty' => 'Tổng số cân phải không âm.']);
        }

        return new self($values['site_id'], strtoupper($values['code']), $opening->format('Y-m-d\TH:i:s.u\Z'), $lines, $total->toString(),
            $counted?->toString(), (bool) $values['count_confirmed'], $values['notes'] ?? null, $creating ? null : (int) $values['version']);
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return ['site_id' => $this->siteId, 'code' => $this->code, 'opening_at' => $this->openingAt, 'lines' => $this->lines,
            'total_qty' => $this->totalQty, 'counted_total_qty' => $this->countedTotalQty, 'count_confirmed' => $this->countConfirmed, 'notes' => $this->notes, 'version' => $this->version];
    }

    /** @param array<array-key, mixed> $input
     * @param  list<string>  $allowed
     */
    private static function allowFields(array $input, array $allowed, string $prefix = ''): void
    {
        foreach (array_keys($input) as $key) {
            if (! in_array($key, $allowed, true)) {
                throw ValidationException::withMessages([$prefix.$key => 'Trường dữ liệu không được hỗ trợ.']);
            }
        }
    }

    private static function quantity(mixed $value, string $field): Quantity
    {
        try {
            return Quantity::of($value);
        } catch (InvalidArgumentException|OverflowException) {
            throw ValidationException::withMessages([$field => 'Số kg phải là chuỗi decimal, tối đa 3 chữ số thập phân và trong giới hạn lưu.']);
        }
    }

    private static function instant(string $value, string $field): DateTimeImmutable
    {
        if (! preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})\z/D', $value)) {
            throw ValidationException::withMessages([$field => 'Thời điểm cần định dạng ISO8601 có múi giờ.']);
        }
        try {
            $date = new DateTimeImmutable($value);
            $errors = DateTimeImmutable::getLastErrors();
            if ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
                throw new InvalidArgumentException;
            }

            $utc = $date->setTimezone(new DateTimeZone('UTC'));
            if ((int) $utc->format('Y') < 1000 || (int) $utc->format('Y') > 9999) {
                throw new InvalidArgumentException;
            }

            return $utc;
        } catch (Throwable) {
            throw ValidationException::withMessages([$field => 'Ngày giờ không hợp lệ.']);
        }
    }
}
