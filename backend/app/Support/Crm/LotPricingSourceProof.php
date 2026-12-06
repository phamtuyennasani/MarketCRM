<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\GoodsReceipt;
use App\Models\Lot;
use App\Models\LotCostVersion;
use App\Models\LotSalePriceSuggestion;
use App\Models\RequestResult;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;

/** Price provenance includes initial prices committed by opening/receipt commands. */
final readonly class LotPricingSourceProof
{
    public function __construct(private PurchasingReceiptProof $receipts, private CanonicalPayload $canonical) {}

    /** @param Collection<int,Lot> $lots
     * @param  Collection<int,LotCostVersion>  $costs
     * @param  Collection<int,LotSalePriceSuggestion>  $sales
     * @return array{costs:array<string,array{valid:bool,source_kind:?string,fingerprint:string}>,sales:array<string,array{valid:bool,source_kind:?string,fingerprint:string}>}
     */
    public function capture(Connection $db, Collection $lots, Collection $costs, Collection $sales, string $capturedAt): array
    {
        $lotMap = $lots->keyBy('id');
        $openingIds = $lots->pluck('opening_balance_id')->filter()->unique()->all();
        $receiptLineIds = $lots->pluck('origin_receipt_line_id')->filter()->unique()->all();
        $receiptIds = $db->table('goods_receipt_lines')->whereIn('id', $receiptLineIds)->pluck('goods_receipt_id')->unique()->all();
        if ($db->table('goods_receipt_lines')->whereIn('goods_receipt_id', $receiptIds)->count() > 20000) {
            throw new DomainError('LOT_PRICING_SCOPE_LIMIT', 'Có quá nhiều dòng nguồn nhập. Hãy chọn phạm vi hẹp hơn.', 422);
        }
        $receiptModels = GoodsReceipt::on($db->getName())->with('lines.lot')->whereIn('id', $receiptIds)->get();
        $receiptProofs = $this->receipts->capture($db, $receiptModels, $capturedAt);
        $receiptMap = $receiptModels->keyBy('id');
        $lineToReceipt = $db->table('goods_receipt_lines')->whereIn('id', $receiptLineIds)->pluck('goods_receipt_id', 'id')->all();
        $openings = $db->table('opening_balances')->whereIn('id', $openingIds)->get()->keyBy('id');
        $openingLines = $db->table('opening_balance_lines')->whereIn('opening_balance_id', $openingIds)->whereIn('lot_id', $lots->pluck('id')->all())->get()->groupBy('lot_id');
        $references = array_values(array_unique([...$openingIds, ...$receiptIds, ...$costs->pluck('id')->all(), ...$sales->pluck('id')->all()]));
        $claims = RequestResult::on($db->getName())->whereIn('result_reference', $references)
            ->whereIn('operation', ['inventory.opening.post', 'inventory.lot-cost.post', 'inventory.lot-sale-price.post', ...array_keys(PurchasingReceiptProof::OPERATIONS)])
            ->get()->groupBy('result_reference');
        $explicitAudits = $db->table('audit_logs')->whereIn('document_id', [...$costs->pluck('id')->all(), ...$sales->pluck('id')->all()])
            ->whereIn('operation', ['inventory.lot-cost.post', 'inventory.lot-sale-price.post'])->pluck('document_id')->flip()->all();
        $openingEvents = $db->table('stock_events')->where('type', 'OPENING')->where('source_document_type', 'OPENING')
            ->whereIn('source_document_id', $openingIds)->get()->keyBy('source_document_id');
        $result = ['costs' => [], 'sales' => []];
        foreach ($costs as $cost) {
            $lot = $lotMap->get($cost->lot_id);
            $claim = $this->claim($claims->get($cost->id, collect()), 'inventory.lot-cost.post', $cost->recorded_by, $capturedAt);
            $payload = $claim?->result_payload;
            $valid = $lot !== null && $claim !== null && is_array($payload)
                && ($payload['document_id'] ?? null) === $cost->id && ($payload['cost_version_id'] ?? null) === $cost->id
                && ($payload['lot_id'] ?? null) === $cost->lot_id && ($payload['unit_cost'] ?? null) === $cost->unit_cost
                && ($payload['cost_version'] ?? null) === $cost->version && ($payload['site_id'] ?? null) === $claim->site_id
                && self::sameTime($payload['recorded_at'] ?? null, $cost->recorded_at->utc()->format('Y-m-d\TH:i:s.u\Z'))
                && $cost->recorded_at->lessThanOrEqualTo($claim->posted_at);
            $kind = $valid ? 'COST_COMMAND' : null;
            $sourceFingerprint = null;
            $mayBeInitial = ! $claims->has($cost->id) && ! isset($explicitAudits[$cost->id]);
            if (! $valid && $mayBeInitial && $lot !== null && $cost->version === 1 && $lot->origin_type === 'OPENING') {
                $opening = $openings->get($lot->opening_balance_id);
                $sourceClaim = $this->claim($claims->get($lot->opening_balance_id, collect()), 'inventory.opening.post', $cost->recorded_by, $capturedAt);
                $event = $openingEvents->get($lot->opening_balance_id);
                $sourcePayload = $sourceClaim?->result_payload;
                $matches = collect($openingLines->get($lot->id, []))->contains(fn ($line): bool => $line->unit_cost === $cost->unit_cost);
                $valid = $opening !== null && $opening->status === 'POSTED' && $opening->posted_by === $cost->recorded_by
                    && $sourceClaim !== null && is_array($sourcePayload) && $event !== null && $event->actor_id === $cost->recorded_by
                    && $sourceClaim->site_id === $opening->site_id
                    && ($sourcePayload['document_id'] ?? null) === $opening->id && ($sourcePayload['status'] ?? null) === 'POSTED'
                    && ($sourcePayload['stock_event_id'] ?? null) === $event->id && $matches
                    && CarbonImmutable::parse($event->posted_at, 'UTC')->lessThanOrEqualTo($sourceClaim->posted_at)
                    && $cost->recorded_at->lessThanOrEqualTo($sourceClaim->posted_at);
                $kind = $valid ? 'OPENING' : null;
                $sourceFingerprint = $this->canonical->hash(['opening' => $opening === null ? null : (array) $opening,
                    'claim' => $sourceClaim?->getAttributes(), 'event' => $event === null ? null : (array) $event]);
            }
            if (! $valid && $mayBeInitial && $lot !== null && $cost->version === 1 && $lot->origin_type === 'SUPPLIER_RECEIPT') {
                $receiptId = $lineToReceipt[$lot->origin_receipt_line_id] ?? null;
                $receipt = $receiptMap->get($receiptId);
                $valid = $receipt !== null && ($receiptProofs[$receipt->id]['valid'] ?? false)
                    && $cost->recorded_by === $receipt->received_by
                    && self::sameTime($cost->recorded_at->utc()->format('Y-m-d\TH:i:s.u\Z'), $receipt->received_at->utc()->format('Y-m-d\TH:i:s.u\Z'));
                $kind = $valid ? self::receiptKind($receiptProofs[$receipt->id]['kind']) : null;
                $sourceFingerprint = $receiptId === null ? null : ($receiptProofs[$receiptId]['fingerprint'] ?? null);
            }
            $result['costs'][$cost->id] = ['valid' => $valid, 'source_kind' => $kind,
                'fingerprint' => $this->canonical->hash(['price' => $cost->getAttributes(), 'claim' => $claim?->getAttributes(), 'source' => $sourceFingerprint])];
        }
        foreach ($sales as $sale) {
            $lot = $lotMap->get($sale->lot_id);
            $claim = $this->claim($claims->get($sale->id, collect()), 'inventory.lot-sale-price.post', $sale->changed_by, $capturedAt);
            $payload = $claim?->result_payload;
            $valid = $lot !== null && $claim !== null && is_array($payload)
                && $claim->site_id === $sale->site_id && ($payload['site_id'] ?? null) === $sale->site_id
                && ($payload['document_id'] ?? null) === $sale->id && ($payload['lot_id'] ?? null) === $sale->lot_id
                && ($payload['suggested_price'] ?? null) === $sale->suggested_price && ($payload['version'] ?? null) === $sale->version
                && self::sameTime($payload['effective_at'] ?? null, $sale->effective_at->utc()->format('Y-m-d\TH:i:s.u\Z'))
                && $sale->effective_at->lessThanOrEqualTo($claim->posted_at);
            $kind = $valid ? 'SALE_COMMAND' : null;
            $sourceFingerprint = null;
            $mayBeInitial = ! $claims->has($sale->id) && ! isset($explicitAudits[$sale->id]);
            if (! $valid && $mayBeInitial && $lot !== null && $sale->version === 1 && $lot->origin_type === 'SUPPLIER_RECEIPT') {
                $receiptId = $lineToReceipt[$lot->origin_receipt_line_id] ?? null;
                $receipt = $receiptMap->get($receiptId);
                $valid = $receipt !== null && ($receiptProofs[$receipt->id]['valid'] ?? false)
                    && $sale->site_id === $receipt->site_id && $sale->changed_by === $receipt->received_by
                    && self::sameTime($sale->effective_at->utc()->format('Y-m-d\TH:i:s.u\Z'), $receipt->received_at->utc()->format('Y-m-d\TH:i:s.u\Z'));
                $kind = $valid ? self::receiptKind($receiptProofs[$receipt->id]['kind']) : null;
                $sourceFingerprint = $receiptId === null ? null : ($receiptProofs[$receiptId]['fingerprint'] ?? null);
            }
            $result['sales'][$sale->id] = ['valid' => $valid, 'source_kind' => $kind,
                'fingerprint' => $this->canonical->hash(['price' => $sale->getAttributes(), 'claim' => $claim?->getAttributes(), 'source' => $sourceFingerprint])];
        }

        return $result;
    }

    /** @param Collection<int,RequestResult> $claims */
    private function claim(Collection $claims, string $operation, string $actor, string $capturedAt): ?RequestResult
    {
        $matches = $claims->filter(fn (RequestResult $claim): bool => $claim->operation === $operation && $claim->actor_user_id === $actor
            && $claim->posted_at !== null && $claim->posted_at->lessThanOrEqualTo(CarbonImmutable::parse($capturedAt)));

        return $matches->count() === 1 ? $matches->first() : null;
    }

    private static function sameTime(?string $left, string $right): bool
    {
        return $left !== null && CarbonImmutable::parse($left, 'UTC')->utc()->format('Y-m-d\TH:i:s.u\Z') === $right;
    }

    private static function receiptKind(?string $kind): ?string
    {
        return match ($kind) {
            'FIELD' => 'FIELD_RECEIPT', 'OFFICE_DIRECT' => 'OFFICE_DIRECT_RECEIPT', 'OFFICE_PLAN' => 'OFFICE_PLAN_RECEIPT', default => null
        };
    }
}
