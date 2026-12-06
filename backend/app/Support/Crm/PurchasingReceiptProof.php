<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\GoodsReceipt;
use App\Models\RequestResult;
use App\Support\Commands\CanonicalPayload;
use App\Support\Decimal\Quantity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

/** Read-only corroboration of actual receipts; an expected plan is never stock evidence. */
final readonly class PurchasingReceiptProof
{
    public const array OPERATIONS = ['purchasing.goods-receipt.receive' => 'FIELD',
        'purchasing.admin-plan-receipt.post' => 'OFFICE_PLAN', 'purchasing.admin-receipt.post' => 'OFFICE_DIRECT'];

    public function __construct(private CanonicalPayload $canonical) {}

    /** @param Collection<int,GoodsReceipt> $receipts
     * @return array<string,array{valid:bool,kind:?string,fingerprint:string}>
     */
    public function capture(Connection $db, Collection $receipts, string $capturedAt): array
    {
        $ids = $receipts->modelKeys();
        $claims = RequestResult::on($db->getName())->whereIn('result_reference', $ids)->whereIn('operation', array_keys(self::OPERATIONS))->get()->groupBy('result_reference');
        $events = $db->table('stock_events')->where('source_document_type', 'GOODS_RECEIPT')->where('type', 'SUPPLIER_RECEIPT')
            ->whereIn('source_document_id', $ids)->get()->groupBy('source_document_id');
        $movements = $db->table('stock_movements')->whereIn('event_id', $events->flatten(1)->pluck('id')->all())->get()->groupBy('event_id');
        $result = [];
        foreach ($receipts as $receipt) {
            $claim = ($claims[$receipt->id] ?? collect())->count() === 1 ? $claims[$receipt->id]->first() : null;
            $event = ($events[$receipt->id] ?? collect())->count() === 1 ? $events[$receipt->id]->first() : null;
            $valid = false;
            try {
                $payload = $claim?->result_payload;
                $field = $claim?->operation === 'purchasing.goods-receipt.receive';
                $valid = $receipt->status === 'POSTED' && $claim !== null && $event !== null && is_array($payload)
                    && $claim->posted_at !== null && $claim->posted_at->lessThanOrEqualTo(CarbonImmutable::parse($capturedAt))
                    && CarbonImmutable::parse($event->posted_at, 'UTC')->lessThanOrEqualTo($claim->posted_at)
                    && $receipt->posted_at->lessThanOrEqualTo($claim->posted_at)
                    && $claim->site_id === $receipt->site_id && $claim->actor_user_id === $receipt->received_by
                    && $event->actor_id === $receipt->received_by && ($payload['document_id'] ?? null) === $receipt->id
                    && ($payload['stock_event_id'] ?? null) === $event->id && ($payload['plan_id'] ?? null) === $receipt->purchase_plan_id
                    && ($payload['status'] ?? null) === 'POSTED' && ($payload['total_qty'] ?? null) === $receipt->total_qty
                    && $receipt->receipt_channel === ($field ? 'FIELD' : 'OFFICE')
                    && ($field ? ($receipt->shift_id !== null && $receipt->business_period_id !== null)
                        : ($receipt->shift_id === null && $receipt->business_period_id === null))
                    && array_key_exists('shift_id', $payload) && $payload['shift_id'] === $receipt->shift_id
                    && array_key_exists('business_period_id', $payload) && $payload['business_period_id'] === $receipt->business_period_id;
                $expected = [];
                $total = Quantity::of('0');
                foreach ($receipt->lines as $line) {
                    $lot = $line->lot;
                    $qty = Quantity::of($line->accepted_qty);
                    $valid = $valid && $qty->isPositive() && $lot !== null && $lot->origin_receipt_line_id === $line->id
                        && $line->purchase_plan_id === $receipt->purchase_plan_id;
                    $key = $receipt->site_id.'|'.($lot->id ?? '').'|'.$line->condition;
                    $expected[$key] = Quantity::of($expected[$key] ?? '0')->plus($qty)->toString();
                    $total = $total->plus($qty);
                }
                $actual = [];
                foreach ($event === null ? [] : ($movements[$event->id] ?? []) as $movement) {
                    $valid = $valid && $movement->shift_id === $receipt->shift_id && $movement->business_period_id === $receipt->business_period_id;
                    $key = $movement->site_id.'|'.$movement->lot_id.'|'.$movement->condition;
                    $actual[$key] = Quantity::of($actual[$key] ?? '0')->plus(Quantity::of($movement->qty_delta))->toString();
                }
                ksort($expected);
                ksort($actual);
                $valid = $valid && $expected !== [] && $expected === $actual && $total->toString() === $receipt->total_qty;
            } catch (Throwable) {
                $valid = false;
            }
            $kind = $valid ? self::OPERATIONS[$claim->operation] : null;
            $result[$receipt->id] = ['valid' => $valid, 'kind' => $kind,
                'fingerprint' => $this->canonical->hash(['receipt' => $receipt->getAttributes(),
                    'lines' => $receipt->lines->map(fn ($line) => $line->getAttributes())->all(),
                    'claim' => $claim?->getAttributes(), 'event' => $event === null ? null : (array) $event,
                    'movements' => $event === null ? [] : collect($movements[$event->id] ?? [])->map(fn ($row) => (array) $row)->all()])];
        }

        return $result;
    }
}
