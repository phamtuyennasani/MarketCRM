<?php

declare(strict_types=1);

namespace App\Modules\Shifts;

use App\Models\CashSource;
use App\Models\CashSourceUse;
use App\Models\ReceivableCutoverBatch;
use App\Models\Site;
use App\Models\SitePaymentSetting;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\ReadSnapshot;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class ShiftOpeningQuery
{
    public function __construct(private ShiftPolicy $policy, private Access $access, private ReadSnapshot $snapshots) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function read(User $actor, array $input): array
    {
        if (array_diff(array_keys($input), ['site_id']) !== []) {
            throw ValidationException::withMessages(['filters' => 'Ngữ cảnh mở ca chỉ nhận điểm bán.']);
        }
        $siteId = Validator::make($input, ['site_id' => ['required', 'uuid']])->validate()['site_id'];
        $this->policy->authorizeOpen($actor, $siteId);

        return $this->snapshots->run(function () use ($actor, $siteId): array {
            $this->policy->authorizeOpen($actor, $siteId);
            $site = Site::on('mysql_report')->whereKey($siteId)->firstOrFail();
            $entry = ['site_id' => $siteId, 'mode' => 'STOCK_ONLY', 'blocked_reason' => null,
                'cash_opening_required' => false, 'permissions' => ['open' => true, 'cash_view' => false, 'cash_open' => false],
                'source_options' => [], 'has_more_sources' => false];
            // Core must return before any financial table is queried.
            if (config('crm.schema_profile') === 'full') {
                $setting = SitePaymentSetting::on('mysql_report')->whereKey($siteId)->first();
                $batch = $setting?->cutover_batch_id ? ReceivableCutoverBatch::on('mysql_report')->whereKey($setting->cutover_batch_id)->where('site_id', $siteId)->first() : null;
                $entry['permissions']['cash_view'] = $this->access->allows($actor, 'cash.view', $siteId);
                $entry['permissions']['cash_open'] = $this->access->allows($actor, 'cash.sessions.open', $siteId);
                if ($batch?->state === 'LEGACY_FROZEN') {
                    $entry['mode'] = 'BLOCKED';
                    $entry['blocked_reason'] = 'PAYMENTS_LEGACY_FROZEN';
                } elseif ($batch?->state === 'ACTIVE' || $setting?->enabled) {
                    $entry['cash_opening_required'] = true;
                    $entry['mode'] = 'STOCK_AND_CASH';
                    if (config('payments.enabled') !== true) {
                        $entry['mode'] = 'BLOCKED';
                        $entry['blocked_reason'] = 'PAYMENTS_NOT_ENABLED';
                    } elseif (! $setting->enabled || $batch?->state !== 'ACTIVE' || $setting->activation_epoch_id === null
                        || $setting->activation_epoch_id !== $batch->activation_epoch_id) {
                        $entry['mode'] = 'BLOCKED';
                        $entry['blocked_reason'] = 'PAYMENTS_SITE_NOT_ACTIVE';
                    }
                    if ($entry['mode'] === 'STOCK_AND_CASH' && $entry['permissions']['cash_view'] && $entry['permissions']['cash_open']) {
                        $sources = CashSource::on('mysql_report')->where('site_id', $siteId)->where('status', 'CONFIRMED')
                            ->whereNotIn('id', CashSourceUse::on('mysql_report')->select('cash_source_id'))
                            ->where(fn ($query) => $query->where('source_kind', 'MANAGER_FUNDING_RECEIPT')
                                ->orWhere(fn ($q) => $q->where('source_kind', 'HANDOVER_RECEIPT')->where('receiver_id', $actor->id)))
                            ->orderByDesc('confirmed_at')->orderByDesc('id')->limit(101)->get();
                        $entry['has_more_sources'] = $sources->count() > 100;
                        $entry['source_options'] = $sources->take(100)->map(fn (CashSource $source): array => [
                            'id' => $source->id, 'code' => $source->code, 'source_kind' => $source->source_kind,
                            'confirmed_amount' => $source->confirmed_amount, 'receiver_id' => $source->receiver_id,
                            'confirmed_at' => $source->confirmed_at->utc()->format('Y-m-d\TH:i:s.u\Z')])->values()->all();
                    }
                }
            }
            if (! $site->is_active || $site->opening_status !== 'READY_TO_OPERATE') {
                $entry['mode'] = 'BLOCKED';
                $entry['blocked_reason'] = 'SITE_NOT_READY';
            }

            return $entry;
        });
    }
}
