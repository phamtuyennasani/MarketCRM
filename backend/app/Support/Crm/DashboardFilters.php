<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Support\Clock\Clock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** ST-001 has one business period and one shared data cutoff. */
final readonly class DashboardFilters
{
    public function __construct(private Clock $clock) {}

    /** @param array<string,mixed> $input
     * @return array{site_id:?string,business_period_id:?string,as_of:string,page:int}
     */
    public function parse(array $input): array
    {
        $input = array_map(fn (mixed $value): mixed => $value === '' ? null : $value, $input);
        $values = Validator::make($input, [
            'site_id' => ['nullable', 'uuid'],
            'business_period_id' => ['nullable', 'uuid'],
            'as_of' => ['nullable', 'date', 'after_or_equal:1000-01-01'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ])->validate();
        $now = CarbonImmutable::instance($this->clock->now())->utc();
        $at = isset($values['as_of']) ? CarbonImmutable::parse($values['as_of'])->utc() : $now;
        if ($at->greaterThan($now)) {
            throw ValidationException::withMessages(['as_of' => 'Thời điểm chốt dữ liệu không được ở tương lai.']);
        }

        return ['site_id' => isset($values['site_id']) ? strtolower($values['site_id']) : null,
            'business_period_id' => isset($values['business_period_id']) ? strtolower($values['business_period_id']) : null,
            'as_of' => $at->format('Y-m-d\TH:i:s.u\Z'), 'page' => (int) ($values['page'] ?? 1)];
    }
}
