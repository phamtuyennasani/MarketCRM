<?php

namespace App\Modules\Shifts;

use App\Models\Shift;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class ShiftQuery
{
    public function __construct(private PeriodPolicy $periods, private ShiftPolicy $policy) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function filters(array $input): array
    {
        return Validator::make($input, ['site_id' => ['nullable', 'uuid'], 'business_period_id' => ['nullable', 'uuid'], 'status' => ['nullable', Rule::in(['OPEN', 'COUNTING', 'CLOSED'])]])->validate();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Shift>
     */
    public function builder(User $actor, array $filters = []): Builder
    {
        $this->policy->authorizeList($actor);
        if ($filters['site_id'] ?? null) {
            $this->policy->authorizeSiteView($actor, $filters['site_id']);
        }

        return Shift::query()->with(['site', 'period', 'responsibleUser'])
            ->whereIn('site_id', $this->periods->visibleSiteIds($actor))
            ->when($filters['site_id'] ?? null, fn ($query, $id) => $query->where('site_id', $id))
            ->when($filters['business_period_id'] ?? null, fn ($query, $id) => $query->where('business_period_id', $id))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderByDesc('opened_at')->orderBy('id');
    }
}
