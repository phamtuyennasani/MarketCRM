<?php

namespace Tests\Feature\Payments\Cutover;

use App\Models\ReceivableCutoverBatch;
use App\Models\ShiftCloseSnapshot;
use App\Models\SitePaymentSetting;
use App\Modules\Payments\Cutover\Actions\ActivateCutover;
use App\Modules\Payments\Cutover\Actions\FreezeLegacy;
use App\Modules\Payments\Cutover\Actions\PrepareCutover;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use Tests\Feature\Payments\Opening\OpeningTestCase;

/** Actual stock commands and public cutover commands; no raw successful activation fixture. */
abstract class CutoverCommandTestCase extends OpeningTestCase
{
    /** @return array<string,mixed> */
    protected function prepareCutover(string $key = 'cutover-prepare'): array
    {
        $result = app(PrepareCutover::class)->handle($this->actor, $key, ['site_id' => $this->site->id,
            'code' => 'CUTOVER-PUBLIC', 'proposed_cutoff_at' => '2026-12-02T09:00:00.000001Z', 'source_note' => 'Đã kiểm tra sổ đối chiếu thực tế.']);
        $this->batch = ReceivableCutoverBatch::query()->findOrFail($result['document_id']);

        return $result;
    }

    protected function closeLegacy(): ShiftCloseSnapshot
    {
        $this->closeCount($this->approveCount($this->saveCount($this->beginCount())));

        return ShiftCloseSnapshot::query()->where('shift_id', $this->shift)->sole();
    }

    /** @return array<string,mixed> */
    protected function freezeInput(?ShiftCloseSnapshot $snapshot = null): array
    {
        $snapshot ??= ShiftCloseSnapshot::query()->where('shift_id', $this->shift)->sole();

        return ['site_id' => $this->site->id, 'cutover_batch_id' => $this->batch->id, 'expected_batch_version' => $this->batch->fresh()->version,
            'expected_setting_version' => SitePaymentSetting::query()->whereKey($this->site->id)->sole()->version,
            'legacy_shift_id' => $snapshot->shift_id, 'legacy_close_snapshot_id' => $snapshot->id, 'expected_basis_fingerprint' => $snapshot->snapshot_fingerprint];
    }

    /** @return array<string,mixed> */
    protected function freezeCutover(string $key = 'cutover-freeze'): array
    {
        $result = app(FreezeLegacy::class)->handle($this->actor, $key, $this->freezeInput());
        $this->batch->refresh();

        return $result;
    }

    protected function nextCutoverPeriod(string $start = '2026-12-03'): string
    {
        $next = app(CreateBusinessPeriod::class)->handle($this->actor, 'cutover-next-create-'.$start,
            ['start_date' => $start, 'end_date' => (new \DateTimeImmutable($start))->modify('+1 day')->format('Y-m-d')]);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'cutover-next-activate-'.$start, ['business_period_id' => $next['document_id'], 'version' => 1]);

        return $next['document_id'];
    }

    /** @return array<string,mixed> */
    protected function activateInput(string $periodId): array
    {
        return ['site_id' => $this->site->id, 'cutover_batch_id' => $this->batch->id, 'expected_batch_version' => $this->batch->fresh()->version,
            'expected_setting_version' => SitePaymentSetting::query()->whereKey($this->site->id)->sole()->version,
            'effective_business_period_id' => $periodId, 'expected_basis_fingerprint' => $this->batch->legacy_basis_fingerprint];
    }

    /** @return array<string,mixed> */
    protected function activateCutover(string $periodId, string $key = 'cutover-activate'): array
    {
        $result = app(ActivateCutover::class)->handle($this->actor, $key, $this->activateInput($periodId));
        $this->batch->refresh();

        return $result;
    }
}
