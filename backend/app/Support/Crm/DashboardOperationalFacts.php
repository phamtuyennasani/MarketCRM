<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Modules\Inventory\Services\LotCostSelector;
use App\Modules\Reporting\Financial\Services\FinancialReportWindow;
use App\Modules\Reporting\Services\ReportMath;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;

final readonly class DashboardOperationalFacts
{
    public function __construct(private LotCostSelector $costs, private DashboardSourceVisibility $visibility) {}

    /** @param array<string,mixed> $filters
     * @param  array<string,bool>  $sections
     * @param  list<array<string,mixed>>  $stock
     * @return array<string,mixed>
     */
    public function capture(Connection $db, array $filters, array $sections, array $stock): array
    {
        $sellable = $stockByProduct = $heldLots = [];
        $held = $stockTotal = '0.000';
        foreach ($stock as $row) {
            if ($row['location_type'] !== 'SITE') {
                continue; // Historical transit stays readable in its own report, not in a stall balance.
            }
            $stockTotal = ReportMath::add($stockTotal, $row['closing_qty']);
            $id = $row['product']['id'];
            $stockByProduct[$id] = [...$row['product'], 'stock_qty' => ReportMath::add($stockByProduct[$id]['stock_qty'] ?? '0.000', $row['closing_qty'])];
            if ($row['condition'] === 'SELLABLE') {
                $sellable[$row['site_id']] = ReportMath::add($sellable[$row['site_id']] ?? '0.000', $row['closing_qty']);
            } elseif ($row['condition'] === 'HOLD') {
                $held = ReportMath::add($held, $row['closing_qty']);
                if (BigDecimal::of($row['closing_qty'])->isPositive()) {
                    $heldLots[$row['lot']['id']] = true;
                }
            }
        }
        $shiftRows = [];
        $totals = ['open_count' => null, 'pending_stock_count' => null, 'closed_count' => null];
        if ($sections['shifts']) {
            $countStatuses = [];
            if ($sections['stock_reviews']) {
                foreach ($db->table('stock_counts')->whereIn('site_id', $filters['site_ids'])->where('business_period_id', $filters['business_period_id'])
                    ->whereIn('status', ['DRAFT', 'SUBMITTED', 'APPROVED', 'POSTING'])->orderByDesc('started_at')->orderByDesc('id')->get(['shift_id', 'status']) as $count) {
                    $countStatuses[$count->shift_id] ??= $count->status;
                }
            }
            $query = $db->table('shifts as s')->leftJoin('users as u', 'u.id', '=', 's.responsible_user_id')
                ->whereIn('s.site_id', $filters['site_ids'])->where('s.business_period_id', $filters['business_period_id']);
            foreach ($query->orderBy('s.site_id')->get(['s.id', 's.site_id', 's.status', 's.responsible_user_id', 'u.name']) as $shift) {
                $shiftRows[$shift->site_id] = ['id' => $shift->id, 'status' => $shift->status,
                    'stock_count_status' => $countStatuses[$shift->id] ?? null,
                    'responsible_user' => $shift->responsible_user_id === null ? null : ['id' => $shift->responsible_user_id, 'name' => $shift->name]];
            }
            $totals = ['open_count' => count(array_filter($shiftRows, fn ($s) => $s['status'] === 'OPEN')),
                'pending_stock_count' => $sections['stock_reviews'] ? count(array_filter($shiftRows,
                    fn ($s) => $s['status'] === 'COUNTING' && $s['stock_count_status'] === 'SUBMITTED')) : null,
                'closed_count' => count(array_filter($shiftRows, fn ($s) => $s['status'] === 'CLOSED'))];
        }
        $stockReviews = $sections['stock_reviews'] ? $db->table('stock_counts')->whereIn('site_id', $filters['site_ids'])->where('status', 'SUBMITTED')->count() : null;
        $cashReviews = $sections['cash_reviews'] ? $db->table('cash_counts')->whereIn('site_id', $filters['site_ids'])->where('status', 'SUBMITTED')->count() : null;
        $reviewAvailable = $stockReviews !== null && $cashReviews !== null;
        $cost = $sections['costs'] ? $this->pendingCosts($db, $filters) : ['available' => false, 'count' => null, 'overdue_count' => null, 'manifest' => []];

        return ['sellable_by_site' => $sellable, 'stock_by_product' => $stockByProduct, 'stock_total' => $sections['stock'] ? $stockTotal : null,
            'shifts_by_site' => $shiftRows, 'site_totals' => $totals,
            'pending_costs' => $cost,
            'pending_reviews' => ['available' => $reviewAvailable, 'stock_available' => $stockReviews !== null, 'cash_available' => $cashReviews !== null,
                'stock_count' => $stockReviews, 'cash_count' => $cashReviews, 'count' => $reviewAvailable ? $stockReviews + $cashReviews : null,
                'basis' => 'CURRENT_STATE', 'period_basis' => 'ALL_PERIODS'],
            'held_stock' => ['available' => $sections['stock'], 'qty' => $sections['stock'] ? $held : null,
                'lot_count' => $sections['stock'] ? count($heldLots) : null]];
    }

    /** Count all eligible lots, including sold-out lots still awaiting their first cost.
     * @param  array<string,mixed>  $filters
     * @return array<string,mixed>
     */
    private function pendingCosts(Connection $db, array $filters): array
    {
        $time = CarbonImmutable::parse($filters['as_of'])->utc();
        $sql = $time->format('Y-m-d H:i:s.u');
        $sites = $filters['site_ids'];
        $lots = $db->table('lots as l')->where(function (Builder $q) use ($sites, $sql, $filters): void {
            $q->whereExists(fn (Builder $s) => $s->selectRaw('1')->from('opening_balances as o')->whereColumn('o.id', 'l.opening_balance_id')
                ->whereIn('o.site_id', $sites)->where('o.status', 'POSTED')->where('o.posted_at', '<=', $sql)
                ->whereExists(function (Builder $e) use ($filters): void {
                    $e->selectRaw('1')->from('stock_events as e')->where('e.source_document_type', 'OPENING')->whereColumn('e.source_document_id', 'o.id');
                    $this->visibility->stockAt($e, $filters['as_of']);
                }))
                ->orWhereExists(fn (Builder $s) => $s->selectRaw('1')->from('goods_receipt_lines as i')->join('goods_receipts as r', 'r.id', '=', 'i.goods_receipt_id')
                    ->whereColumn('i.id', 'l.origin_receipt_line_id')->whereIn('r.site_id', $sites)->where('r.status', 'POSTED')->where('r.posted_at', '<=', $sql)
                    ->whereExists(function (Builder $e) use ($filters): void {
                        $e->selectRaw('1')->from('stock_events as e')->where('e.source_document_type', 'GOODS_RECEIPT')->whereColumn('e.source_document_id', 'r.id');
                        $this->visibility->stockAt($e, $filters['as_of']);
                    }))
                ->orWhereExists(function (Builder $s) use ($sites, $sql, $filters): void {
                    $s->selectRaw('1')->from('stock_movements as m')->join('stock_events as e', 'e.id', '=', 'm.event_id')
                        ->whereColumn('m.lot_id', 'l.id')->whereIn('m.site_id', $sites)->where('e.posted_at', '<=', $sql);
                    $this->visibility->stockAt($s, $filters['as_of']);
                });
        })->orderBy('l.id')->limit(20001)->get(['l.id', 'l.cost_due_date', 'l.cost_due_timezone']);
        FinancialReportWindow::limit($lots->count());
        $costs = $this->costs->select(array_values(array_map(fn ($l): string => $l->id, $lots->all())), $filters['as_of'], $db->getName(),
            fn ($query) => $this->visibility->costsAt($query, $filters['as_of']));
        $count = $overdue = 0;
        foreach ($lots as $lot) {
            if ($costs[$lot->id]['cost_status'] !== 'PENDING') {
                continue;
            }
            $count++;
            if ($lot->cost_due_date !== null && $time->setTimezone($lot->cost_due_timezone)->format('Y-m-d') > $lot->cost_due_date) {
                $overdue++;
            }
        }

        return ['available' => true, 'count' => $count, 'overdue_count' => $overdue,
            'basis' => 'SAVED_COST_DUE_DATE', 'manifest' => array_values($costs)];
    }
}
