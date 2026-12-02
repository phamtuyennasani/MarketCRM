<?php

namespace App\Modules\Shifts;

use App\Models\Shift;

final class ShiftResource
{
    /** @return array<string, mixed> */
    public static function make(Shift $shift): array
    {
        return ['id' => $shift->id, 'site_id' => $shift->site_id,
            'site' => ['id' => $shift->site_id, 'code' => $shift->site->code, 'name' => $shift->site->name],
            'business_period_id' => $shift->business_period_id,
            'period' => ['id' => $shift->business_period_id, 'code' => $shift->period->code, 'label' => $shift->period->label, 'start_date' => $shift->period->start_date->format('Y-m-d'), 'end_date' => $shift->period->end_date->format('Y-m-d'), 'status' => $shift->period->status],
            'status' => $shift->status, 'operating_mode' => $shift->operating_mode, 'version' => $shift->version,
            'responsible_user' => ['id' => $shift->responsible_user_id, 'name' => $shift->responsibleUser->name],
            'opened_by' => $shift->opened_by, 'opened_at' => $shift->opened_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'closed_by' => $shift->closed_by, 'closed_at' => $shift->closed_at?->utc()->format('Y-m-d\TH:i:s.u\Z')];
    }
}
