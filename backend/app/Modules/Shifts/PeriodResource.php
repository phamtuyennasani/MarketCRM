<?php

namespace App\Modules\Shifts;

use App\Models\BusinessPeriod;
use App\Models\User;

final class PeriodResource
{
    public function __construct(private PeriodPolicy $policy) {}

    /** @return array<string, mixed> */
    public function make(User $actor, BusinessPeriod $period): array
    {
        $this->policy->authorizeView($actor, $period);
        $all = $this->policy->manages($actor);
        $ids = $this->policy->visibleSiteIds($actor);
        $shifts = $period->shifts()->with(['site', 'period', 'responsibleUser'])->when(! $all, fn ($query) => $query->whereIn('site_id', $ids))->get()->keyBy('site_id');
        $participants = $period->participants()->with('site')->when(! $all, fn ($query) => $query->whereIn('site_id', $ids))->orderBy('site_id')->get();

        return ['id' => $period->id, 'code' => $period->code, 'label' => $period->label, 'start_date' => $period->start_date->format('Y-m-d'), 'end_date' => $period->end_date->format('Y-m-d'), 'timezone' => $period->timezone, 'status' => $period->status, 'version' => $period->version,
            'activated_at' => $period->activated_at?->utc()->format('Y-m-d\TH:i:s.u\Z'), 'closed_at' => $period->closed_at?->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'participants' => $participants->map(fn ($participant) => ['site_id' => $participant->site_id, 'site_code' => $participant->site->code, 'site_name' => $participant->site->name, 'is_active' => $participant->site->is_active, 'opening_status' => $participant->site->opening_status, 'participation_status' => $participant->participation_status, 'skip_reason' => $participant->skip_reason, 'skipped_by' => $participant->skipped_by, 'skipped_at' => $participant->skipped_at?->utc()->format('Y-m-d\TH:i:s.u\Z'), 'can_view_shift' => in_array($participant->site_id, $ids, true), 'shift' => isset($shifts[$participant->site_id]) ? (in_array($participant->site_id, $ids, true) ? ShiftResource::make($shifts[$participant->site_id], $actor) : $shifts[$participant->site_id]->only(['id', 'status'])) : null])->all(),
            'permissions' => ['manage' => $all]];
    }
}
