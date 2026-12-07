<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\GoodsReceipt;
use App\Models\PurchasePlan;
use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Reporting\Services\ReportMath;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;
use Brick\Math\BigDecimal;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** ST-002 current-state read adapter. No stock, purchasing or export writer is invoked. */
final readonly class PurchasingReadModel
{
    public function __construct(private PurchasingAccess $access, private ReadSnapshot $snapshot,
        private PurchasingReceiptProof $proof, private Clock $clock,
        private CanonicalPayload $canonical) {}

    /** @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function read(User $actor, array $filters): array
    {
        $sites = $this->access->sites($actor, $filters['site_id']);
        $grants = $this->access->grants($actor, $sites);
        $capturedAt = $this->clock->now()->format('Y-m-d\TH:i:s.u\Z');
        $result = $this->snapshot->run(function (Connection $db) use ($filters, $sites, $grants, $capturedAt): array {
            $query = PurchasePlan::on($db->getName())->with(['site', 'supplier'])->whereIn('site_id', $sites);
            $this->filterHeaders($query, $filters, $grants);
            $plans = $query->orderBy('id')->limit(20001)->get();
            if ($plans->count() > 20000) {
                $this->scopeLimit();
            }
            $receipts = GoodsReceipt::on($db->getName())->whereIn('site_id', $sites)->whereIn('purchase_plan_id', $plans->modelKeys())
                ->orderBy('id')->limit(20001)->get();
            if ($receipts->count() > 20000
                || $db->table('purchase_plan_lines')->whereIn('purchase_plan_id', $plans->modelKeys())->count() > 20000
                || $db->table('goods_receipt_lines')->whereIn('goods_receipt_id', $receipts->modelKeys())->count() > 20000) {
                $this->scopeLimit();
            }
            $plans->load('lines');
            $receipts->load('lines.lot');
            $proofs = $this->proof->capture($db, $receipts, $capturedAt);
            $byPlan = $receipts->groupBy('purchase_plan_id');
            $rows = [];
            $source = [];
            foreach ($plans as $plan) {
                $canReceipts = in_array($plan->site_id, $grants['goods-receipts.view'], true);
                $canSuppliers = in_array($plan->site_id, $grants['suppliers.view'], true);
                $manage = in_array($plan->site_id, $grants['purchase-plans.manage'], true);
                $costs = in_array($plan->site_id, $grants['costs.view'], true);
                $manageCosts = in_array($plan->site_id, $grants['costs.manage'], true);
                $createReceipt = in_array($plan->site_id, $grants['goods-receipts.create'], true);
                $active = (bool) $plan->site->is_active;
                $hasCosts = $plan->lines->contains(fn ($line): bool => $line->optional_expected_cost !== null);
                $planReceipts = $byPlan[$plan->id] ?? collect();
                $planned = '0.000';
                $received = '0.000';
                $remaining = '0.000';
                foreach ($plan->lines as $line) {
                    $planned = ReportMath::add($planned, $line->planned_qty);
                    $received = ReportMath::add($received, $line->received_qty);
                    $left = Quantity::of($line->planned_qty)->minus(Quantity::of($line->received_qty));
                    $remaining = ReportMath::add($remaining, $left->isNegative() ? '0.000' : $left->toString());
                }
                $actual = '0.000';
                $proven = true;
                $direct = null;
                foreach ($planReceipts as $receipt) {
                    $proven = $proven && $proofs[$receipt->id]['valid'];
                    $actual = ReportMath::add($actual, $receipt->total_qty);
                    if ($proofs[$receipt->id]['valid'] && $proofs[$receipt->id]['kind'] === 'OFFICE_DIRECT') {
                        $direct = $receipt;
                    }
                }
                $proven = $proven && $actual === $received;
                $remainingPositive = BigDecimal::of($remaining)->isPositive();
                $publish = $active && $manage && $plan->status === 'DRAFT';
                $permissions = ['view' => true, 'manage' => $manage,
                    'edit' => $active && $manage && $canSuppliers && (! $hasCosts || $costs) && $plan->status === 'DRAFT',
                    'publish' => $publish, 'send' => $publish,
                    'cancel' => $active && $manage && in_array($plan->status, ['DRAFT', 'SENT'], true) && $planReceipts->isEmpty() && ! BigDecimal::of($received)->isPositive(),
                    'close_short' => $active && $manage && in_array($plan->status, ['SENT', 'PARTIAL'], true) && $proven && $remainingPositive,
                    'copy' => $active && $manage && $canSuppliers && (! $hasCosts || ($costs && $manageCosts)),
                    'receive' => $active && $plan->site->opening_status === 'READY_TO_OPERATE' && $manage && $canReceipts && $createReceipt
                        && $proven && in_array($plan->status, ['SENT', 'PARTIAL'], true),
                    'suppliers_view' => $canSuppliers, 'costs_view' => $costs, 'costs_manage' => $manageCosts];
                $deliveryRefs = $canReceipts ? $planReceipts->sortByDesc('received_at')->pluck('delivery_ref')->filter()->unique()->values()->all() : [];
                $latestReceipt = $canReceipts ? $planReceipts->sortByDesc('received_at')->first() : null;
                $status = self::status($plan->status);
                $row = ['kind' => 'PLAN', 'source_kind' => 'PURCHASE_PLAN', 'id' => $plan->id, 'code' => $plan->code,
                    'plan_id' => $plan->id, 'version' => $plan->version, 'site_id' => $plan->site_id, 'site' => $plan->site->only(['id', 'code', 'name']),
                    'supplier' => $canSuppliers ? $plan->supplier->only(['id', 'code', 'name']) : null,
                    'supplier_id' => $canSuppliers ? $plan->supplier_id : null,
                    'supplier_available' => $permissions['suppliers_view'],
                    'delivery_refs' => $deliveryRefs, 'delivery_ref' => $deliveryRefs[0] ?? null,
                    'expected_date' => $plan->expected_date->format('Y-m-d'), 'received_at' => $latestReceipt?->received_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
                    'planned_qty' => $planned, 'received_qty' => $proven ? $received : null,
                    'remaining_qty' => $proven ? $remaining : null, 'quantities_available' => $proven,
                    'quantity_unavailable_reason' => $proven ? null : 'UNPROVEN_RECEIPT',
                    'product_count' => $plan->lines->count(), 'receipt_count' => $canReceipts ? $planReceipts->count() : null,
                    'raw_status' => $plan->status, 'display_status' => $proven ? $status : 'UNKNOWN',
                    'label' => self::label($plan->status, $proven ? $remaining : null).($proven ? '' : ' · Chưa đủ bằng chứng'),
                    'shortage_open' => $plan->status === 'PARTIAL' && $proven && $remainingPositive,
                    'permissions' => $permissions, 'detail_url' => '/crm/purchase-plans/'.$plan->id,
                    'detail_api_url' => '/api/office/v1/purchase-plans/'.$plan->id];
                if ($canReceipts && $direct !== null && $planReceipts->count() === 1) {
                    $status = 'CONFIRMED';
                    $row = [...$row, 'kind' => 'DIRECT_RECEIPT', 'source_kind' => 'ADMIN_DIRECT', 'id' => $direct->id, 'code' => $direct->code,
                        'version' => $direct->version, 'expected_date' => null, 'planned_qty' => null,
                        'received_qty' => $direct->total_qty, 'remaining_qty' => '0.000', 'raw_status' => $direct->status,
                        'quantities_available' => true, 'quantity_unavailable_reason' => null,
                        'display_status' => 'CONFIRMED', 'label' => 'Admin nhập trực tiếp · Đã tăng tồn', 'shortage_open' => false,
                        'permissions' => ['view' => true, 'edit' => false, 'publish' => false, 'close_short' => false,
                            'receive' => false, 'suppliers_view' => $permissions['suppliers_view']],
                        'detail_url' => '/crm/goods-receipts/'.$direct->id,
                        'detail_api_url' => '/api/office/v1/goods-receipts/'.$direct->id];
                }
                if ($filters['status'] !== 'ALL' && $status !== $filters['status']) {
                    continue;
                }
                $rows[] = $row;
                $source[$plan->id] = ['plan' => $plan->getAttributes(), 'lines' => $plan->lines->map(fn ($line) => $line->getAttributes())->all(),
                    'receipts' => $planReceipts->map(fn ($receipt) => $proofs[$receipt->id]['fingerprint'])->all()];
            }
            usort($rows, static fn (array $a, array $b): int => strcmp($b['received_at'] ?? $b['expected_date'] ?? '', $a['received_at'] ?? $a['expected_date'] ?? '') ?: strcmp($a['id'], $b['id']));
            $allRows = $rows;
            $count = count($rows);
            $lastPage = max(1, (int) ceil($count / 4));
            $page = min($filters['page'], $lastPage);
            $selected = $filters['site_id'] === null ? null : $db->table('sites')->where('id', $filters['site_id'])->first(['id', 'code', 'name']);
            $receiptCoverage = count($grants['goods-receipts.view']) === count($sites);
            $result = ['captured_at' => $capturedAt, 'basis' => 'CURRENT_STATE', 'filters' => [...$filters, 'page' => $page],
                'selected_site' => $selected === null ? null : [...(array) $selected, 'label' => $selected->name],
                'summary' => $this->summary($rows, $byPlan, $proofs, $receiptCoverage),
                'records' => ['data' => array_slice($rows, ($page - 1) * 4, 4),
                    'pagination' => ['page' => $page, 'last_page' => $lastPage, 'total' => $count, 'per_page' => 4]],
                'scope' => ['site_ids' => $sites, 'plans_available' => true, 'receipts_available' => $receiptCoverage,
                    'suppliers_available' => count($grants['suppliers.view']) === count($sites)]];
            $fingerprint = $result;
            unset($fingerprint['captured_at']);
            $result['source_fingerprint'] = $this->canonical->hash(['presentation' => $fingerprint, 'all_filtered_rows' => $allRows, 'sources' => $source]);

            return $result;
        });
        $this->access->assertCurrent($actor, $sites, $grants);

        return $result;
    }

    /** Filtering precedes all bounds, so a code or status search can narrow a large authorized history.
     * @param  Builder<PurchasePlan>  $query
     * @param  array<string,mixed>  $filters
     * @param  array<string,list<string>>  $grants
     */
    private function filterHeaders(Builder $query, array $filters, array $grants): void
    {
        $statuses = match ($filters['status']) {
            'DRAFT' => ['DRAFT'], 'WAITING' => ['SENT'], 'CONFIRMED' => ['RECEIVED'],
            'SHORT' => ['PARTIAL', 'CLOSED_SHORT'], default => [],
        };
        if ($statuses !== []) {
            $query->whereIn('status', $statuses);
        }
        if ($filters['search'] === '') {
            return;
        }
        $search = '%'.str_replace(['=', '%', '_'], ['==', '=%', '=_'], $filters['search']).'%';
        $query->where(function (Builder $query) use ($search, $grants): void {
            $query->whereRaw("CONVERT(purchase_plans.code USING utf8mb4) LIKE ? ESCAPE '='", [$search]);
            if ($grants['suppliers.view'] !== []) {
                $query->orWhere(fn (Builder $supplier) => $supplier->whereIn('purchase_plans.site_id', $grants['suppliers.view'])
                    ->whereHas('supplier', fn (Builder $names) => $names->whereRaw("CONVERT(suppliers.name USING utf8mb4) LIKE ? ESCAPE '='", [$search])));
            }
            if ($grants['goods-receipts.view'] !== []) {
                $query->orWhere(fn (Builder $actual) => $actual->whereIn('purchase_plans.site_id', $grants['goods-receipts.view'])
                    ->whereHas('receipts', fn (Builder $receipts) => $receipts->where(fn (Builder $codes) => $codes
                        ->whereRaw("CONVERT(goods_receipts.code USING utf8mb4) LIKE ? ESCAPE '='", [$search])
                        ->orWhereRaw("CONVERT(goods_receipts.delivery_ref USING utf8mb4) LIKE ? ESCAPE '='", [$search]))));
            }
        });
    }

    private function scopeLimit(): never
    {
        throw new DomainError('PURCHASING_SCOPE_LIMIT', 'Phạm vi có quá nhiều chứng từ hoặc dòng hàng. Hãy thu hẹp bằng sạp, trạng thái hoặc mã phiếu.', 422);
    }

    /** @param list<array<string,mixed>> $rows
     * @param  Collection<string,mixed>  $byPlan
     * @param  array<string,array<string,mixed>>  $proofs
     * @return array<string,mixed>
     */
    private function summary(array $rows, $byPlan, array $proofs, bool $receiptCoverage): array
    {
        $drafts = 0;
        $waiting = 0;
        $waitingQty = '0.000';
        $shortages = [];
        $shortageQty = '0.000';
        $shortagesAvailable = true;
        $confirmed = ['FIELD' => 0, 'OFFICE_DIRECT' => 0, 'OFFICE_PLAN' => 0];
        foreach ($rows as $row) {
            if ($row['kind'] === 'PLAN' && $row['raw_status'] === 'DRAFT') {
                $drafts++;
            }
            if ($row['kind'] === 'PLAN' && $row['raw_status'] === 'SENT') {
                $waiting++;
                $waitingQty = ReportMath::add($waitingQty, $row['planned_qty']);
            }
            if ($row['kind'] === 'PLAN' && $row['raw_status'] === 'PARTIAL') {
                $shortagesAvailable = $shortagesAvailable && $row['quantities_available'];
                if ($row['shortage_open']) {
                    $shortages[] = $row;
                    $shortageQty = ReportMath::add($shortageQty, $row['remaining_qty']);
                }
            }
            foreach ($byPlan[$row['plan_id']] ?? [] as $receipt) {
                if (! $proofs[$receipt->id]['valid']) {
                    $receiptCoverage = false;
                } else {
                    $confirmed[$proofs[$receipt->id]['kind']]++;
                }
            }
        }
        usort($shortages, static fn (array $a, array $b): int => strcmp($a['expected_date'], $b['expected_date']) ?: strcmp($a['id'], $b['id']));
        $oldest = $shortages[0] ?? null;

        return ['drafts' => ['available' => true, 'count' => $drafts],
            'waiting' => ['available' => true, 'count' => $waiting, 'planned_qty' => $waitingQty],
            'confirmed' => ['available' => $receiptCoverage, 'count' => $receiptCoverage ? array_sum($confirmed) : null,
                'field_count' => $receiptCoverage ? $confirmed['FIELD'] : null,
                'office_direct_count' => $receiptCoverage ? $confirmed['OFFICE_DIRECT'] : null,
                'office_plan_count' => $receiptCoverage ? $confirmed['OFFICE_PLAN'] : null],
            'shortages' => ['available' => $shortagesAvailable, 'count' => $shortagesAvailable ? count($shortages) : null,
                'remaining_qty' => $shortagesAvailable ? $shortageQty : null,
                'preview' => ! $shortagesAvailable || $oldest === null ? null : ['code' => $oldest['code'], 'remaining_qty' => $oldest['remaining_qty']]]];
    }

    private static function status(string $raw): string
    {
        return match ($raw) {
            'DRAFT' => 'DRAFT', 'SENT' => 'WAITING', 'RECEIVED' => 'CONFIRMED',
            'PARTIAL', 'CLOSED_SHORT' => 'SHORT', default => 'CANCELLED'
        };
    }

    private static function label(string $raw, ?string $remaining): string
    {
        $humanRemaining = $remaining === null ? null : str_replace('.', ',', str_contains($remaining, '.') ? rtrim(rtrim($remaining, '0'), '.') : $remaining);

        return match ($raw) {
            'DRAFT' => 'Nháp · Chưa tăng tồn', 'SENT' => 'Chờ sạp nhận', 'RECEIVED' => 'Đã nhập đủ',
            'PARTIAL' => $remaining === null ? 'Nhận một phần' : 'Nhận thiếu '.$humanRemaining.' kg',
            'CLOSED_SHORT' => 'Đã đóng thiếu', 'CANCELLED' => 'Đã hủy', default => $raw
        };
    }
}
