<?php

declare(strict_types=1);

namespace App\Modules\Payments\Cutover\Services;

use App\Models\ShiftCloseSnapshot;
use App\Modules\Payments\CashClose\Services\CashCloseRows;
use App\Modules\Payments\Cutover\Data\CutoverResults;
use App\Support\Commands\CanonicalPayload;
use App\Support\Decimal\Quantity;

/** Proves frozen stock-close facts; mutable current lot costs are deliberately not read. */
final class LegacySnapshotProof
{
    public function __construct(private CashCloseRows $rows, private CanonicalPayload $canonical) {}

    /** @return array<string,mixed> */
    public function read(string $id, string $siteId, string $connection = 'mysql_report', bool $lock = false): array
    {
        $model = ShiftCloseSnapshot::on($connection)->whereKey($id)->where('site_id', $siteId)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        CutoverState::check($model !== null, 'CUTOVER_LEGACY_SNAPSHOT_MISSING');
        $snapshot = $model->attributesToArray();
        $shift = $this->rows->row('shifts', $model->shift_id, $connection, $lock);
        $count = $this->rows->row('stock_counts', $model->stock_count_id, $connection, $lock);
        CutoverState::check($shift['site_id'] === $siteId && $shift['status'] === 'CLOSED' && $shift['operating_mode'] === 'STOCK_ONLY'
            && $shift['business_period_id'] === $model->business_period_id && $count['site_id'] === $siteId && $count['shift_id'] === $shift['id']
            && $count['business_period_id'] === $shift['business_period_id'] && $count['status'] === 'POSTED'
            && $count['approved_version'] === $model->stock_count_version && $count['version'] === $model->stock_count_version + 1
            && CutoverResults::utc($shift['closed_at']) === $model->closed_at->utc()->format('Y-m-d\TH:i:s.u\Z'), 'CUTOVER_LEGACY_SNAPSHOT_SCOPE');
        $frozen = ['site_id' => $siteId, 'shift_id' => $shift['id'], 'business_period_id' => $model->business_period_id,
            'stock_count_id' => $count['id'], 'stock_count_version' => $model->stock_count_version, 'closed_by' => $model->closed_by,
            'cutoff_at' => $model->cutoff_at->utc()->format('Y-m-d\TH:i:s.u\Z'), 'cutoff_total_qty' => $model->cutoff_total_qty,
            'cutoff_sales_qty' => $model->cutoff_sales_qty, 'cutoff_sales_amount' => $model->cutoff_sales_amount,
            'actual_total_qty' => Quantity::of($model->actual_total_qty)->toString(), 'new_waste_total_qty' => Quantity::of($model->new_waste_total_qty)->toString(),
            'adjustment_total_qty' => Quantity::of($model->adjustment_total_qty)->toString(), 'book_rows' => $model->book_rows, 'actual_rows' => $model->actual_rows,
            'cutoff_totals' => $model->cutoff_totals, 'source_manifest' => $model->source_manifest, 'close_event_ids' => $model->close_event_ids, 'version' => 1];
        if ($model->physical_lots !== null) {
            $frozen['physical_lots'] = $model->physical_lots;
        }
        $costs = [];
        foreach ($model->costLots()->orderBy('lot_id')->when($lock, fn ($q) => $q->lockForUpdate())->get() as $cost) {
            $costs[] = ['lot_id' => $cost->lot_id, 'cost_status' => $cost->cost_status, 'cost_version_id' => $cost->cost_version_id,
                'cost_version_number' => $cost->cost_version_number, 'cost_recorded_at' => $cost->cost_recorded_at?->utc()->format('Y-m-d\TH:i:s.u\Z')];
        }
        $frozen += ['closed_at' => $model->closed_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'cost_snapshot_at' => $model->cost_snapshot_at->utc()->format('Y-m-d\TH:i:s.u\Z'), 'cost_lots' => $costs];
        CutoverState::check($model->version === 1 && $this->canonical->hash($frozen) === $model->snapshot_fingerprint
            && $model->cutoff_at->lessThanOrEqualTo($model->closed_at), 'CUTOVER_LEGACY_SNAPSHOT_FINGERPRINT');
        $result = ['document_id' => $model->id, 'status' => 'CLOSED', 'version' => 1, 'site_id' => $siteId, 'shift_id' => $shift['id'],
            'business_period_id' => $shift['business_period_id'], 'shift_version' => $shift['version'], 'stock_count_id' => $count['id'],
            'count_version' => $count['version'], 'closed_at' => $frozen['closed_at']];
        $payload = ['shift_id' => $shift['id'], 'data' => ['stock_count_id' => $count['id'], 'stock_count_version' => $model->stock_count_version,
            'version' => $shift['version'] - 1]];
        $claims = $this->rows->read('request_results', $connection, ['operation' => 'shifts.close', 'site_id' => $siteId,
            'actor_user_id' => $model->closed_by, 'result_reference' => $model->id], $lock);
        CutoverState::check(count($claims) === 1 && $claims[0]['posted_at'] !== null
            && $claims[0]['payload_hash'] === $this->canonical->hash(['site_id' => $siteId, 'payload' => $payload])
            && is_array($claims[0]['result_payload']) && $this->canonical->hash($claims[0]['result_payload']) === $this->canonical->hash($result), 'CUTOVER_LEGACY_CLOSE_CLAIM');

        return ['snapshot' => $snapshot, 'shift' => $shift, 'count' => $count, 'cost_lots' => $costs, 'claim' => $claims[0], 'fingerprint' => $model->snapshot_fingerprint];
    }
}
