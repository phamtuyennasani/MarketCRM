<?php

namespace App\Modules\Payments;

use App\Models\ReceivableCutoverBatch;
use App\Models\Site;
use App\Models\SitePaymentSetting;
use App\Modules\Payments\Contracts\ShiftModePolicy;
use App\Support\Errors\DomainError;

final class FullShiftModePolicy implements ShiftModePolicy
{
    public function __construct(private PaymentRuntime $runtime) {}

    public function modeForLockedSite(Site $site): string
    {
        $this->runtime->assertFull();
        $setting = SitePaymentSetting::query()->where('site_id', $site->id)->lockForUpdate()->first();
        $batch = $setting?->cutover_batch_id === null ? null : ReceivableCutoverBatch::query()->whereKey($setting->cutover_batch_id)->lockForUpdate()->first();
        if ($batch?->state === 'LEGACY_FROZEN') {
            throw new DomainError('PAYMENTS_LEGACY_FROZEN', 'Điểm bán đã khóa chuyển sổ; không mở thêm ca kho cũ.', 409);
        }
        if ($batch?->state === 'ACTIVE' || $setting?->enabled) {
            $this->runtime->active($site->id);

            return 'STOCK_AND_CASH';
        }

        return 'STOCK_ONLY';
    }
}
