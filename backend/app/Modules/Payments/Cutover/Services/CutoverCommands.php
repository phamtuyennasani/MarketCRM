<?php

declare(strict_types=1);

namespace App\Modules\Payments\Cutover\Services;

use App\Models\BusinessPeriod;
use App\Models\ReceivableCutoverBatch;
use App\Models\Shift;
use App\Models\Site;
use App\Models\SitePaymentSetting;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Payments\Cutover\Data\ActivateCutoverData;
use App\Modules\Payments\Cutover\Data\CutoverResults as Results;
use App\Modules\Payments\Cutover\Data\FreezeLegacyData;
use App\Modules\Payments\Cutover\Data\PrepareCutoverData;
use App\Modules\Payments\LegacyOpeningBasis;
use App\Modules\Shifts\CalendarLocks;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use Illuminate\Support\Str;

final class CutoverCommands
{
    public function __construct(private CommandRunner $commands, private CutoverResultLookup $lookup, private CalendarLocks $calendar,
        private CutoverState $state, private LegacySnapshotProof $snapshots, private LegacyOpeningBasis $legacy,
        private Clock $clock, private AuditWriter $audit) {}

    /** @return array<string,mixed> */
    public function run(User $actor, string $key, PrepareCutoverData|FreezeLegacyData|ActivateCutoverData $input): array
    {
        $v = $input->values;
        $operation = $input instanceof PrepareCutoverData ? Results::PREPARE : ($input instanceof FreezeLegacyData ? Results::FREEZE : Results::ACTIVATE);
        $this->lookup->authorize($actor, $operation, $v['site_id']);
        $context = new CommandContext($actor->id, $operation, $key, $v['site_id']);

        return $this->commands->run($context, $input->payload(), function () use ($actor, $input, $v, $context): array {
            $sites = $this->calendar->acquire([$v['site_id']]);
            $this->lookup->authorize($actor, $context->operation, $v['site_id']);
            $site = $sites->first();
            CutoverState::check($site !== null && $site->is_active
                && ($input instanceof PrepareCutoverData || $site->opening_status === 'READY_TO_OPERATE'), 'CUTOVER_SITE_NOT_READY');
            $setting = SitePaymentSetting::query()->whereKey($site->id)->lockForUpdate()->first();
            if ($input instanceof PrepareCutoverData) {
                CutoverState::check($setting === null || (! $setting->enabled && $setting->cutover_batch_id === null), 'CUTOVER_ALREADY_SELECTED');
                CutoverState::check(! ReceivableCutoverBatch::query()->where('site_id', $site->id)->where('code', $v['code'])->exists(), 'CUTOVER_CODE_CONFLICT');
                $batch = ReceivableCutoverBatch::query()->create(['site_id' => $site->id, 'code' => $v['code'], 'state' => 'PREPARING', 'version' => 1,
                    'proposed_cutoff_at' => $v['proposed_cutoff_at'], 'source_note' => $v['source_note'], 'created_by' => $actor->id]);
                if ($setting === null) {
                    $setting = SitePaymentSetting::query()->create(['site_id' => $site->id, 'enabled' => false, 'cutover_batch_id' => $batch->id, 'version' => 1]);
                } else {
                    CutoverState::check($setting->version < 4294967295, 'CUTOVER_VERSION_OVERFLOW');
                    $setting->fill(['cutover_batch_id' => $batch->id, 'version' => $setting->version + 1])->save();
                }
            } else {
                $batch = ReceivableCutoverBatch::query()->whereKey($v['cutover_batch_id'])->where('site_id', $site->id)->lockForUpdate()->first();
                CutoverState::check($batch !== null && $setting !== null && $setting->cutover_batch_id === $batch->id
                    && ! $setting->enabled && $batch->version === $v['expected_batch_version'] && $setting->version === $v['expected_setting_version'], 'CUTOVER_VERSION_CONFLICT');
                $this->state->read($batch->id, 'mysql', true);
                CutoverState::check($setting->version < 4294967295, 'CUTOVER_VERSION_OVERFLOW');
                if ($input instanceof FreezeLegacyData) {
                    $this->freeze($actor, $site, $batch, $v);
                    $setting->fill(['version' => $setting->version + 1])->save();
                } else {
                    $this->activate($actor, $site, $batch, $setting, $v);
                }
            }
            $result = Results::fromSourceFacts($batch->attributesToArray(), $context->operation, $setting->version);
            $this->state->assertPosting($batch->id, $context);
            $this->audit->record($context, $context->operation, after: $result, documentId: $batch->id);

            return $result;
        }, fn (array $result) => $this->lookup->authorizeResult($actor, $context, $result));
    }

    /** @param array<string,mixed> $v */
    private function freeze(User $actor, Site $site, ReceivableCutoverBatch $batch, array $v): void
    {
        CutoverState::check($batch->state === 'PREPARING', 'CUTOVER_NOT_PREPARING');
        CutoverState::check(! Shift::query()->where('site_id', $site->id)->whereIn('status', ['OPEN', 'COUNTING'])->exists(), 'CUTOVER_LEGACY_SHIFT_OPEN');
        $basis = $this->snapshots->read($v['legacy_close_snapshot_id'], $site->id, 'mysql', true);
        $period = BusinessPeriod::query()->whereKey($basis['shift']['business_period_id'])->lockForUpdate()->firstOrFail();
        $latest = Shift::query()->join('business_periods', 'business_periods.id', '=', 'shifts.business_period_id')
            ->where('shifts.site_id', $site->id)->orderByDesc('business_periods.start_date')->select('shifts.id')->first();
        $now = $this->clock->now();
        CutoverState::check($basis['shift']['id'] === $v['legacy_shift_id'] && $latest?->id === $v['legacy_shift_id']
            && $basis['fingerprint'] === $v['expected_basis_fingerprint']
            && Results::utc($basis['snapshot']['closed_at']) <= $now->format('Y-m-d\TH:i:s.u\Z')
            && Results::utc($basis['claim']['posted_at']) <= $now->format('Y-m-d\TH:i:s.u\Z')
            && ($batch->proposed_cutoff_at === null || $batch->proposed_cutoff_at->lessThanOrEqualTo($now)), 'CUTOVER_LEGACY_BASIS_CHANGED');
        $batch->fill(['state' => 'LEGACY_FROZEN', 'version' => 2, 'final_cutoff_at' => $now, 'frozen_at' => $now, 'frozen_by' => $actor->id,
            'legacy_shift_id' => $basis['shift']['id'], 'legacy_business_period_id' => $period->id,
            'legacy_close_snapshot_id' => $v['legacy_close_snapshot_id'], 'legacy_basis_fingerprint' => $basis['fingerprint']])->save();
        $this->legacy->locked($site->id, $batch->id);
    }

    /** @param array<string,mixed> $v */
    private function activate(User $actor, Site $site, ReceivableCutoverBatch $batch, SitePaymentSetting $setting, array $v): void
    {
        CutoverState::check($batch->state === 'LEGACY_FROZEN' && $batch->legacy_basis_fingerprint === $v['expected_basis_fingerprint'], 'CUTOVER_LEGACY_BASIS_CHANGED');
        $this->legacy->locked($site->id, $batch->id);
        $period = BusinessPeriod::query()->whereKey($v['effective_business_period_id'])->lockForUpdate()->first();
        $legacyPeriod = BusinessPeriod::query()->whereKey($batch->legacy_business_period_id)->lockForUpdate()->firstOrFail();
        CutoverState::check($period !== null && $period->status === 'ACTIVE' && $period->start_date->greaterThan($legacyPeriod->start_date)
            && ! Shift::query()->where('site_id', $site->id)->where('business_period_id', $period->id)->exists(), 'CUTOVER_EFFECTIVE_PERIOD_INVALID');
        $participant = $period->participants()->where('site_id', $site->id)->lockForUpdate()->first();
        CutoverState::check($participant?->participation_status !== 'SKIPPED', 'CUTOVER_EFFECTIVE_SITE_SKIPPED');
        $epoch = (string) Str::uuid();
        $now = $this->clock->now();
        $batch->fill(['state' => 'ACTIVE', 'version' => 3, 'activation_epoch_id' => $epoch, 'effective_business_period_id' => $period->id,
            'activated_by' => $actor->id, 'activated_at' => $now])->save();
        $setting->fill(['enabled' => true, 'activation_epoch_id' => $epoch, 'activated_by' => $actor->id,
            'activated_at' => $now, 'version' => $setting->version + 1])->save();
    }
}
