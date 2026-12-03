<?php

namespace App\Modules\Shifts;

use App\Models\CashSession;
use App\Models\Shift;
use App\Models\User;
use App\Modules\Cash\Queries\CashQuery;
use App\Modules\Identity\Access;

final class ShiftResource
{
    /** @return array<string, mixed> */
    public static function make(Shift $shift, ?User $actor = null): array
    {
        $result = ['id' => $shift->id, 'site_id' => $shift->site_id,
            'site' => ['id' => $shift->site_id, 'code' => $shift->site->code, 'name' => $shift->site->name],
            'business_period_id' => $shift->business_period_id,
            'period' => ['id' => $shift->business_period_id, 'code' => $shift->period->code, 'label' => $shift->period->label, 'start_date' => $shift->period->start_date->format('Y-m-d'), 'end_date' => $shift->period->end_date->format('Y-m-d'), 'status' => $shift->period->status],
            'status' => $shift->status, 'operating_mode' => $shift->operating_mode, 'version' => $shift->version,
            'responsible_user' => ['id' => $shift->responsible_user_id, 'name' => $shift->responsibleUser->name],
            'opened_by' => $shift->opened_by, 'opened_at' => $shift->opened_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'closed_by' => $shift->closed_by, 'closed_at' => $shift->closed_at?->utc()->format('Y-m-d\TH:i:s.u\Z')];
        if ($actor !== null && config('crm.schema_profile') === 'full' && $shift->operating_mode === 'STOCK_AND_CASH'
            && app(Access::class)->allows($actor, 'cash.view', $shift->site_id)) {
            $cash = CashSession::query()->where('shift_id', $shift->id)->where('site_id', $shift->site_id)->first();
            if ($cash !== null) {
                $result['cash_session'] = CashQuery::sessionResult($cash);
            }
        }

        return $result;
    }
}
