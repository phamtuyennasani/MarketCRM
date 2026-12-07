<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\GoodsReceipt;
use App\Models\PurchasePlan;
use App\Models\PurchasePlanLine;
use App\Support\Errors\DomainError;
use Brick\Math\BigDecimal;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;

/** Bounded selected-document stock evidence, including internal history when its presentation is masked. */
final readonly class PlanDetailSource
{
    public const int LIMIT = 20000;

    public function __construct(private PurchasingReceiptProof $proof) {}

    /** @return array{plan:PurchasePlan,receipt:?GoodsReceipt,lines:Collection<int,PurchasePlanLine>,receipts:Collection<int,GoodsReceipt>,proofs:array<string,array{valid:bool,kind:?string,fingerprint:string}>} */
    public function capture(Connection $db, string $kind, string $id, string $siteId, bool $costs, string $asOf): array
    {
        $selectedReceipt = $kind === 'RECEIPT' ? GoodsReceipt::on($db->getName())->whereKey($id)->where('site_id', $siteId)->firstOrFail() : null;
        $planId = $selectedReceipt === null ? $id : $selectedReceipt->purchase_plan_id;
        $plan = PurchasePlan::on($db->getName())->with('site')->whereKey($planId)->where('site_id', $siteId)->firstOrFail();
        $lineQuery = $db->table('purchase_plan_lines')->where('purchase_plan_id', $plan->id);
        $receiptQuery = $db->table('goods_receipts')->where('site_id', $siteId)
            ->when($selectedReceipt !== null, static fn (Builder $q): Builder => $q->where('id', $id), static fn (Builder $q): Builder => $q->where('purchase_plan_id', $plan->id));
        $this->bounded($db, clone $lineQuery);
        $this->bounded($db, clone $receiptQuery);
        $receiptIds = $receiptQuery->orderBy('id')->pluck('id')->all();
        $this->bounded($db, $db->table('goods_receipt_lines')->whereIn('goods_receipt_id', $receiptIds));
        $eventQuery = $db->table('stock_events')->where('source_document_type', 'GOODS_RECEIPT')->where('type', 'SUPPLIER_RECEIPT')->whereIn('source_document_id', $receiptIds);
        $this->bounded($db, clone $eventQuery);
        $eventIds = $eventQuery->pluck('id')->all();
        $this->bounded($db, $db->table('stock_movements')->whereIn('event_id', $eventIds));
        $movementKeys = [];
        foreach ($db->table('stock_movements as m')->join('stock_locations as location', 'location.id', '=', 'm.location_id')
            ->whereIn('m.event_id', $eventIds)->get(['m.event_id', 'm.site_id', 'm.location_type', 'm.lot_id', 'm.condition',
                'location.type as actual_location_type', 'location.site_id as actual_site_id']) as $movement) {
            $key = $movement->event_id.'|'.$movement->lot_id.'|'.$movement->condition;
            if ($movement->location_type !== 'SITE' || $movement->actual_location_type !== 'SITE'
                || $movement->site_id !== $movement->actual_site_id || isset($movementKeys[$key])) {
                $this->inconsistent();
            }
            $movementKeys[$key] = true;
        }
        $this->bounded($db, $db->table('request_results')->whereIn('result_reference', $receiptIds)->whereIn('operation', array_keys(PurchasingReceiptProof::OPERATIONS)));
        $lines = PurchasePlanLine::on($db->getName())->with('product')->where('purchase_plan_id', $plan->id)->orderBy('line_no')->get();
        $relations = ['site', 'lines.product', 'lines.lot'];
        if ($costs) {
            $relations[] = 'lines.lot.currentCostVersion';
        }
        $receipts = GoodsReceipt::on($db->getName())->with($relations)->whereIn('id', $receiptIds)->orderByDesc('received_at')->orderBy('id')->get();
        $proofs = $this->proof->capture($db, $receipts, $asOf);
        $byLine = $lines->keyBy('id');
        $received = [];
        foreach ($receipts as $receipt) {
            if (! ($proofs[$receipt->id]['valid'] ?? false) || $receipt->purchase_plan_id !== $plan->id || $receipt->site_id !== $siteId) {
                $this->inconsistent();
            }
            foreach ($receipt->lines as $line) {
                $source = $byLine->get($line->purchase_plan_line_id);
                $lot = $line->lot;
                if ($source === null || $source->product_id !== $line->product_id || $lot === null
                    || $lot->origin_type !== 'SUPPLIER_RECEIPT' || $lot->product_id !== $line->product_id
                    || $lot->original_qty !== $line->accepted_qty || ! $lot->origin_received_at?->equalTo($receipt->received_at)
                    || ! $lot->fifo_at->equalTo($receipt->received_at)) {
                    $this->inconsistent();
                }
                $received[$source->id] = (string) BigDecimal::of($received[$source->id] ?? '0.000')->plus($line->accepted_qty)->toScale(3);
            }
        }
        if ($kind === 'PLAN') {
            foreach ($lines as $line) {
                if (! BigDecimal::of($line->planned_qty)->isPositive() || BigDecimal::of($line->received_qty)->isNegative()
                    || ! BigDecimal::of($line->received_qty)->isEqualTo($received[$line->id] ?? '0.000')) {
                    $this->inconsistent();
                }
            }
            if ($lines->isEmpty()) {
                $this->inconsistent();
            }
        }

        return ['plan' => $plan, 'receipt' => $selectedReceipt === null ? null : $receipts->firstWhere('id', $selectedReceipt->id),
            'lines' => $lines, 'receipts' => $receipts, 'proofs' => $proofs];
    }

    private function bounded(Connection $db, Builder $query): void
    {
        if ($db->query()->fromSub($query->selectRaw('1 as plan_detail_source')->limit(self::LIMIT + 1), 'plan_detail_source_limit')->count() > self::LIMIT) {
            throw new DomainError('PLAN_DETAIL_SOURCE_LIMIT', 'Nguồn chứng từ vượt giới hạn 20.000 bản ghi; chưa thể cung cấp chi tiết đầy đủ.', 422);
        }
    }

    private function inconsistent(): never
    {
        throw new DomainError('PLAN_DETAIL_SOURCE_INCONSISTENT', 'Lượng nhận, dòng kế hoạch hoặc bằng chứng ghi sổ chưa khớp đầy đủ. Vui lòng đối chiếu nguồn trước khi xử lý.', 409);
    }
}
