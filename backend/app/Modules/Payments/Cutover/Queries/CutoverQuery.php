<?php

declare(strict_types=1);

namespace App\Modules\Payments\Cutover\Queries;

use App\Models\BusinessPeriod;
use App\Models\Customer;
use App\Models\CustomerSiteAccount;
use App\Models\ReceivableCutoverBatch;
use App\Models\Shift;
use App\Models\ShiftCloseSnapshot;
use App\Models\SitePaymentSetting;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Cutover\Services\CutoverState;
use App\Modules\Payments\PaymentRuntime;
use App\Support\Http\PageParameters;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class CutoverQuery
{
    public function __construct(private Access $access, private PaymentRuntime $runtime, private ReadSnapshot $snapshots, private CutoverState $state) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function filters(array $input, bool $siteRequired = true): array
    {
        if (array_diff(array_keys($input), ['site_id', 'state', 'page', 'per_page']) !== []) {
            throw ValidationException::withMessages(['filters' => 'Bộ lọc chuyển sổ không được hỗ trợ.']);
        }

        return Validator::make($input, ['site_id' => [$siteRequired ? 'required' : 'nullable', 'uuid'],
            'state' => ['nullable', Rule::in(['PREPARING', 'LEGACY_FROZEN', 'ACTIVE', 'CANCELLED'])]])->validate();
    }

    /** @param array<string,mixed> $filters
     * @param  list<string>|null  $siteIds
     * @return array<string,mixed>
     */
    public function listing(User $actor, array $filters, PageParameters $page, ?array $siteIds = null): array
    {
        $this->runtime->assertFull();
        $siteIds ??= [$filters['site_id']];
        $this->access->authorizeSites($actor, 'payments.cutover.manage', $siteIds);

        return $this->snapshots->run(function () use ($actor, $filters, $page, $siteIds): array {
            $this->access->authorizeSites($actor, 'payments.cutover.manage', $siteIds);
            $query = ReceivableCutoverBatch::on('mysql_report')->whereIn('site_id', $siteIds);
            if (($filters['state'] ?? '') !== '') {
                $query->where('state', $filters['state']);
            }
            $total = (clone $query)->count();
            $items = $query->orderByDesc('created_at')->orderByDesc('id')->forPage($page->page, $page->perPage)->get();
            $settings = SitePaymentSetting::on('mysql_report')->whereKey($items->pluck('site_id')->unique()->values()->all())->get()->keyBy('site_id');

            return ['data' => $items->map(fn (ReceivableCutoverBatch $batch): array => $this->batch($batch, $settings->get($batch->site_id)))->values()->all(),
                'meta' => ['current_page' => $page->page, 'per_page' => $page->perPage, 'total' => $total,
                    'last_page' => max(1, (int) ceil($total / $page->perPage))]];
        });
    }

    /** @return array<string,mixed> */
    public function show(User $actor, string $id): array
    {
        $this->runtime->assertFull();

        return $this->snapshots->run(function () use ($actor, $id): array {
            $batch = ReceivableCutoverBatch::on('mysql_report')->whereKey($id)->firstOrFail();
            $this->authorize($actor, $batch->site_id);
            $setting = SitePaymentSetting::on('mysql_report')->whereKey($batch->site_id)->first();
            $entry = $this->batch($batch, $setting);
            $entry['legacy_basis'] = $batch->legacy_close_snapshot_id !== null ? $this->basis($batch->site_id, $batch->legacy_close_snapshot_id) : null;
            $entry['freeze_candidate'] = $batch->state === 'PREPARING' ? $this->basis($batch->site_id) : null;
            $entry['has_open_legacy_shift'] = Shift::on('mysql_report')->where('site_id', $batch->site_id)
                ->where('operating_mode', 'STOCK_ONLY')->whereIn('status', ['OPEN', 'COUNTING'])->exists();
            $entry['activation_periods'] = BusinessPeriod::on('mysql_report')->where('status', 'ACTIVE')->orderBy('start_date')
                ->get(['id', 'code', 'label', 'start_date', 'end_date'])->map(fn (BusinessPeriod $period): array => [
                    'id' => $period->id, 'code' => $period->code, 'label' => $period->label,
                    'start_date' => $period->start_date->format('Y-m-d'), 'end_date' => $period->end_date->format('Y-m-d')])->values()->all();
            $canReadAccounts = $this->access->allows($actor, 'payments.view', $batch->site_id)
                && $this->access->allows($actor, 'customers.view', $batch->site_id);
            $entry['permissions'] = ['manage' => true, 'view_accounts' => $canReadAccounts,
                'initialize_accounts' => $canReadAccounts && $this->access->allows($actor, 'receivables.initialize', $batch->site_id),
                'view_legacy_shift' => $this->access->allows($actor, 'shifts.view', $batch->site_id)];
            if ($canReadAccounts) {
                $ready = CustomerSiteAccount::on('mysql_report')->where('site_id', $batch->site_id)->where('initialization_status', 'READY')->count();
                $entry['accounts'] = ['ready_count' => $ready, 'not_initialized_count' => max(0, Customer::on('mysql_report')->count() - $ready)];
            }

            return $entry;
        });
    }

    private function authorize(User $actor, string $siteId): void
    {
        $this->runtime->assertFull();
        $this->access->authorize($actor, 'payments.cutover.manage', $siteId);
    }

    /** @return array<string,mixed> */
    private function batch(ReceivableCutoverBatch $batch, ?SitePaymentSetting $setting): array
    {
        $this->state->read($batch->id, 'mysql_report');

        return ['id' => $batch->id, 'site_id' => $batch->site_id, 'code' => $batch->code, 'state' => $batch->state,
            'version' => $batch->version, 'source_note' => $batch->source_note,
            'proposed_cutoff_at' => $batch->proposed_cutoff_at?->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'final_cutoff_at' => $batch->final_cutoff_at?->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'legacy_shift_id' => $batch->legacy_shift_id, 'legacy_close_snapshot_id' => $batch->legacy_close_snapshot_id,
            'legacy_basis_fingerprint' => $batch->legacy_basis_fingerprint,
            'created_by' => $batch->created_by, 'created_at' => $batch->created_at?->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'frozen_by' => $batch->frozen_by, 'frozen_at' => $batch->frozen_at?->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'activation_epoch_id' => $batch->activation_epoch_id, 'effective_business_period_id' => $batch->effective_business_period_id,
            'activated_by' => $batch->activated_by, 'activated_at' => $batch->activated_at?->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'setting' => $setting ? ['version' => $setting->version, 'enabled' => $setting->enabled,
                'cutover_batch_id' => $setting->cutover_batch_id, 'activation_epoch_id' => $setting->activation_epoch_id] : null,
            'runtime_enabled' => config('payments.enabled') === true];
    }

    /** @return array<string,mixed>|null */
    private function basis(string $siteId, ?string $snapshotId = null): ?array
    {
        $snapshot = ShiftCloseSnapshot::on('mysql_report')->where('shift_close_snapshots.site_id', $siteId)
            ->whereHas('shift', fn ($query) => $query->where('operating_mode', 'STOCK_ONLY')->where('status', 'CLOSED'))
            ->when($snapshotId !== null, fn ($query) => $query->whereKey($snapshotId))
            ->join('business_periods', 'business_periods.id', '=', 'shift_close_snapshots.business_period_id')
            ->orderByDesc('business_periods.start_date')->select('shift_close_snapshots.*')->first();
        if (! $snapshot) {
            return null;
        }
        $period = BusinessPeriod::on('mysql_report')->whereKey($snapshot->business_period_id)->firstOrFail();

        return ['shift_id' => $snapshot->shift_id, 'snapshot_id' => $snapshot->id,
            'business_period_id' => $period->id, 'period_code' => $period->code, 'period_label' => $period->label,
            'closed_at' => $snapshot->closed_at->utc()->format('Y-m-d\TH:i:s.u\Z'), 'fingerprint' => $snapshot->snapshot_fingerprint];
    }
}
