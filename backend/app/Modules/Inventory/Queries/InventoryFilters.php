<?php

namespace App\Modules\Inventory\Queries;

use App\Support\Clock\Clock;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

final class InventoryFilters
{
    public function __construct(private Clock $clock) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function stock(array $input, bool $market = false, bool $movements = false, bool $allowAllSites = false): array
    {
        $values = Validator::make($input, [
            'site_id' => [$market ? 'prohibited' : ($allowAllSites ? 'nullable' : 'required'), 'uuid'],
            'product_id' => ['nullable', 'uuid'], 'lot_id' => [$market ? 'prohibited' : 'nullable', 'uuid'],
            'condition' => ['nullable', Rule::in(['SELLABLE', 'HOLD'])],
            'as_of' => ['nullable', 'string'], 'cost_as_of' => [$market ? 'prohibited' : 'nullable', 'string'], 'from_at' => [$movements ? 'nullable' : 'prohibited', 'string'], 'to_at' => [$movements ? 'nullable' : 'prohibited', 'string'],
        ])->validate();
        foreach (['as_of', 'cost_as_of', 'from_at', 'to_at'] as $field) {
            if (isset($values[$field])) {
                $instant = $this->instant($values[$field], $field);
                if ($instant > $this->clock->now()) {
                    throw ValidationException::withMessages([$field => 'Mốc tra cứu không được ở tương lai.']);
                }
                $values[$field] = $instant->format('Y-m-d\TH:i:s.u\Z');
            }
        }
        if (isset($values['from_at'], $values['to_at']) && $values['from_at'] > $values['to_at']) {
            throw ValidationException::withMessages(['to_at' => 'Mốc kết thúc phải từ mốc bắt đầu trở đi.']);
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function openings(array $input): array
    {
        return Validator::make($input, ['site_id' => ['nullable', 'uuid'], 'status' => ['nullable', Rule::in(['DRAFT', 'POSTED', 'CANCELLED'])], 'search' => ['nullable', 'string', 'max:100']])->validate();
    }

    public function instant(string $value, string $field): DateTimeImmutable
    {
        if (! preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})\z/D', $value)) {
            throw ValidationException::withMessages([$field => 'Thời điểm phải là ISO8601 có múi giờ.']);
        }
        try {
            $instant = new DateTimeImmutable($value);
            $errors = DateTimeImmutable::getLastErrors();
            if (($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || (int) $instant->format('Y') < 1000 || (int) $instant->format('Y') > 9999) {
                throw new \InvalidArgumentException;
            }

            return $instant->setTimezone(new DateTimeZone('UTC'));
        } catch (Throwable) {
            throw ValidationException::withMessages([$field => 'Ngày giờ không hợp lệ.']);
        }
    }
}
