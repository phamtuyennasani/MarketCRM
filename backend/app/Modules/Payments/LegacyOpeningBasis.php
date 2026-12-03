<?php

namespace App\Modules\Payments;

use App\Models\ReceivableCutoverBatch;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\ShiftCloseSnapshot;
use App\Models\SitePaymentSetting;
use App\Support\Errors\DomainError;

final class LegacyOpeningBasis
{
    public function __construct(private PaymentRuntime $runtime) {}

    /** Caller has the site lock. This does not activate, freeze or change any state. */
    public function locked(string $siteId, string $batchId): ReceivableCutoverBatch
    {
        $this->runtime->assertFull();
        $setting = SitePaymentSetting::query()->where('site_id', $siteId)->lockForUpdate()->first();
        $batch = ReceivableCutoverBatch::query()->whereKey($batchId)->where('site_id', $siteId)->lockForUpdate()->first();
        if (! $setting || $setting->cutover_batch_id !== $batchId || ! $batch
            || ! in_array($batch->state, ['LEGACY_FROZEN', 'ACTIVE'], true) || $batch->final_cutoff_at === null
            || $batch->legacy_basis_fingerprint === null || $batch->legacy_shift_id === null || $batch->legacy_close_snapshot_id === null) {
            throw new DomainError('RECEIVABLE_CUTOVER_NOT_FROZEN', 'Nợ đầu cần đợt chuyển sổ đã khóa và đúng căn cứ cuối cùng.', 409);
        }
        // Laravel's default DateTime SQL binding format drops fractional seconds.
        // The frozen cutoff and all persisted timestamps retain six digits.
        $cutoff = $batch->final_cutoff_at->utc()->format('Y-m-d H:i:s.u');
        if (Shift::query()->where('site_id', $siteId)->where('operating_mode', 'STOCK_ONLY')->where('status', '<>', 'CLOSED')->exists()
            || Shift::query()->where('site_id', $siteId)->where('operating_mode', 'STOCK_ONLY')->where('closed_at', '>', $cutoff)->exists()
            || Sale::query()->where('site_id', $siteId)->where('status', 'POSTED')->where('posted_at', '>', $cutoff)
                ->whereHas('shift', fn ($query) => $query->where('operating_mode', 'STOCK_ONLY'))->exists()) {
            throw new DomainError('RECEIVABLE_LEGACY_BASIS_CHANGED', 'Sổ cũ còn vận hành hoặc thay đổi sau mốc khóa. Cần đối chiếu lại.', 409);
        }
        $shift = Shift::query()->whereKey($batch->legacy_shift_id)->where('site_id', $siteId)->where('business_period_id', $batch->legacy_business_period_id)->first();
        $snapshot = ShiftCloseSnapshot::query()->whereKey($batch->legacy_close_snapshot_id)->where('site_id', $siteId)
            ->where('shift_id', $batch->legacy_shift_id)->where('business_period_id', $batch->legacy_business_period_id)->first();
        if (! $shift || $shift->status !== 'CLOSED' || $shift->operating_mode !== 'STOCK_ONLY' || ! $snapshot
            || $snapshot->snapshot_fingerprint !== $batch->legacy_basis_fingerprint || $snapshot->closed_at->greaterThan($batch->final_cutoff_at)) {
            throw new DomainError('RECEIVABLE_LEGACY_BASIS_CHANGED', 'Chứng cứ chốt ca cũ không khớp đợt chuyển sổ.', 409);
        }

        return $batch;
    }
}
