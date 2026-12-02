<?php

namespace App\Modules\Shifts;

use App\Models\BusinessPeriod;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class PeriodQuery
{
    public function __construct(private PeriodPolicy $policy) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function filters(array $input): array
    {
        return Validator::make($input, ['status' => ['nullable', Rule::in(['DRAFT', 'ACTIVE', 'CLOSING', 'CLOSED', 'CANCELLED'])], 'from_date' => ['nullable', 'date_format:Y-m-d'], 'to_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from_date']])->validate();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<BusinessPeriod>
     */
    public function builder(User $actor, array $filters = []): Builder
    {
        $this->policy->authorizeList($actor);
        $ids = $this->policy->visibleSiteIds($actor);

        return BusinessPeriod::query()->when(! $this->policy->manages($actor), fn ($query) => $query->whereHas('participants', fn ($query) => $query->whereIn('site_id', $ids)))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['from_date'] ?? null, fn ($query, $date) => $query->where('start_date', '>=', $date))
            ->when($filters['to_date'] ?? null, fn ($query, $date) => $query->where('start_date', '<=', $date))
            ->orderByDesc('start_date')->orderBy('id');
    }
}
