<?php

namespace App\Modules\Payments;

use App\Models\ReceivableCutoverBatch;
use App\Models\SitePaymentSetting;
use App\Support\Errors\DomainError;

final class PaymentRuntime
{
    public function assertFull(): void
    {
        if (config('crm.schema_profile') !== 'full') {
            throw new DomainError('PAYMENTS_MODULE_UNAVAILABLE', 'Chức năng tài chính chưa được cài đặt.', 409);
        }
    }

    /** Caller holds the site lock before acquiring these financial configuration locks. */
    public function active(string $siteId): SitePaymentSetting
    {
        $this->assertFull();
        if (config('payments.enabled') !== true) {
            throw new DomainError('PAYMENTS_NOT_ENABLED', 'Nghiệp vụ tiền chưa được cho phép vận hành.', 409);
        }
        $setting = SitePaymentSetting::query()->where('site_id', $siteId)->lockForUpdate()->first();
        $batch = $setting?->cutover_batch_id === null ? null : ReceivableCutoverBatch::query()->whereKey($setting->cutover_batch_id)->lockForUpdate()->first();
        if (! $setting || ! $setting->enabled || ! $batch || $batch->site_id !== $siteId || $batch->state !== 'ACTIVE'
            || $setting->activation_epoch_id === null || $setting->activation_epoch_id !== $batch->activation_epoch_id) {
            throw new DomainError('PAYMENTS_SITE_NOT_ACTIVE', 'Điểm bán chưa được kích hoạt tài chính.', 409);
        }

        return $setting;
    }
}
