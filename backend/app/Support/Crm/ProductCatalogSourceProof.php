<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Throwable;
use UnexpectedValueException;

/** Quantity-only, read-only corroboration of native document/claim/ledger chains. */
final class ProductCatalogSourceProof
{
    public const int LIMIT = 20000;

    private const array RECEIPTS = ['purchasing.goods-receipt.receive', 'purchasing.admin-plan-receipt.post', 'purchasing.admin-receipt.post'];

    /** Rebuilt for each capture; indexes never hold grants or survive into another projection.
     * @var array<string,array<string,list<array<string,mixed>>>>
     */
    private array $byParent = [];

    /** @var array<string,list<array<string,mixed>>> */
    private array $eventsBySource = [];

    public function __construct(private CanonicalPayload $canonical) {}

    /** @param list<string> $sites
     * @param  array{received:bool,sold:bool,waste:bool}  $allowed
     * @return array{metrics:array<string,array<string,mixed>>,fingerprint:string}
     */
    public function capture(Connection $db, array $sites, array $allowed, string $asOf): array
    {
        $facts = $this->load($db, $sites, $allowed, $asOf);
        $this->index($facts);
        $result = [];
        foreach ($allowed as $metric => $available) {
            $result[$metric] = ['available' => $available, 'qty' => '0.000', 'products' => [], 'invalid_products' => [], 'invalid_all' => false];
        }
        $used = [];
        $visibility = [];
        $validSales = [];
        foreach ($facts['sales'] as $sale) {
            $lines = $this->children('sale_items', 'sale_id', $sale['id']);
            try {
                $proof = $this->sale($sale, $lines, $facts, $asOf);
                $validSales[$sale['id']] = true;
                $visibility['sale:'.$sale['id']] = $proof['visible'];
                $used[$proof['event_id']] = true;
                if ($allowed['sold'] && $proof['visible']) {
                    $this->add($result['sold'], $lines, 'qty', false);
                }
            } catch (Throwable) {
                $validSales[$sale['id']] = false;
                if ($allowed['sold']) {
                    $this->invalidate($result['sold'], $lines, $this->sourceEvents($facts, 'SALE', $sale['id']), $facts);
                }
            }
        }
        if ($allowed['received']) {
            foreach ($facts['receipts'] as $receipt) {
                $lines = $this->children('receipt_lines', 'goods_receipt_id', $receipt['id']);
                try {
                    $proof = $this->receipt($receipt, $lines, $facts, $asOf);
                    $used[$proof['event_id']] = true;
                    $visibility['receipt:'.$receipt['id']] = $proof['visible'];
                    if ($proof['visible']) {
                        $this->add($result['received'], $lines, 'accepted_qty', false);
                    }
                } catch (Throwable) {
                    $this->invalidate($result['received'], $lines, $this->sourceEvents($facts, 'GOODS_RECEIPT', $receipt['id']), $facts);
                }
            }
        }
        if ($allowed['sold']) {
            foreach ($facts['voids'] as $void) {
                $lines = $this->children('void_lines', 'sale_correction_id', $void['id']);
                try {
                    $proof = $this->void($void, $lines, $facts, $validSales, $asOf);
                    $used[$proof['event_id']] = true;
                    $visibility['void:'.$void['id']] = $proof['visible'];
                    if ($proof['visible']) {
                        $this->add($result['sold'], $lines, 'qty', true);
                    }
                } catch (Throwable) {
                    $this->invalidate($result['sold'], $lines, $this->sourceEvents($facts, 'SALE_CORRECTION', $void['id']), $facts);
                }
            }
        }
        if ($allowed['waste']) {
            foreach ($facts['wastes'] as $waste) {
                $lines = $this->children('waste_lines', 'waste_document_id', $waste['id']);
                $type = $waste['stock_count_id'] !== null ? 'STOCK_COUNT_WASTE' : ($waste['sale_return_id'] !== null ? 'SALE_RETURN_WASTE' : 'WASTE_DOCUMENT');
                try {
                    $proof = $this->waste($waste, $lines, $facts, $validSales, $asOf);
                    $used[$proof['event_id']] = true;
                    $visibility['waste:'.$waste['id']] = $proof['visible'];
                    if ($proof['visible']) {
                        $this->add($result['waste'], $lines, 'qty', false);
                    }
                } catch (Throwable) {
                    $this->invalidate($result['waste'], $lines, $this->sourceEvents($facts, $type, $waste['id']), $facts);
                }
            }
        }
        // Orphan or incorrectly typed activity must not silently disappear into a valid zero.
        foreach ($facts['events'] as $event) {
            $metric = match ($event['type']) {
                'SUPPLIER_RECEIPT' => 'received', 'SALE', 'SALE_VOID' => 'sold', 'WASTE' => 'waste', default => null
            };
            if ($metric !== null && $allowed[$metric] && ! isset($used[$event['id']])) {
                $this->invalidate($result[$metric], [], [$event], $facts);
            }
        }
        foreach ($result as &$metric) {
            foreach ($metric['products'] as $product => $qty) {
                if (BigDecimal::of($qty)->isNegative()) {
                    $metric['invalid_products'][$product] = true;
                }
            }
            $metric['available'] = $metric['available'] && ! $metric['invalid_all'] && $metric['invalid_products'] === [];
        }
        unset($metric);

        return ['metrics' => $result, 'fingerprint' => $this->canonical->hash(['facts' => $facts, 'visibility' => $visibility, 'metrics' => $result])];
    }

    /** @param list<string> $sites
     * @param  array{received:bool,sold:bool,waste:bool}  $allowed
     * @return array<string,array<string,array<string,mixed>>>
     */
    private function load(Connection $db, array $sites, array $allowed, string $asOf): array
    {
        $f = array_fill_keys(['receipts', 'receipt_lines', 'sales', 'sale_items', 'sale_groups', 'voids', 'void_lines', 'wastes', 'waste_lines',
            'returns', 'return_lines', 'counts', 'count_lines', 'count_physical', 'snapshots', 'events', 'movements', 'lots', 'locations', 'shifts', 'claims'], []);
        if (! in_array(true, $allowed, true)) {
            return $f;
        }
        $at = CarbonImmutable::parse($asOf)->utc()->format('Y-m-d H:i:s.u');
        $headers = static fn (string $table): Builder => $db->table($table)->whereIn('site_id', $sites)->where('status', 'POSTED')->where('posted_at', '<=', $at);
        if ($allowed['received']) {
            $f['receipts'] = $this->rows($headers('goods_receipts'), ['id', 'purchase_plan_id', 'site_id', 'shift_id', 'business_period_id', 'received_by', 'received_at', 'posted_at', 'status', 'version', 'receipt_channel', 'total_qty']);
            $f['receipt_lines'] = $this->rows($db->table('goods_receipt_lines')->whereIn('goods_receipt_id', array_keys($f['receipts'])),
                ['id', 'goods_receipt_id', 'purchase_plan_id', 'product_id', 'condition', 'accepted_qty']);
        }
        if ($allowed['sold']) {
            $f['sales'] = $this->rows($headers('sales'), ['id', 'site_id', 'shift_id', 'business_period_id', 'seller_id', 'status', 'version', 'posted_at', 'total_qty']);
            $f['voids'] = $this->rows($headers('sale_corrections')->where('type', 'VOID'),
                ['id', 'sale_id', 'site_id', 'shift_id', 'business_period_id', 'posted_by', 'posted_at', 'status', 'version', 'type', 'confirmed_not_delivered', 'affected_qty']);
            $f['void_lines'] = $this->rows($db->table('sale_correction_lines')->whereIn('sale_correction_id', array_keys($f['voids'])),
                ['id', 'sale_correction_id', 'correction_type', 'sale_id', 'sale_group_id', 'sale_item_id', 'lot_id', 'product_id', 'qty']);
        }
        if ($allowed['waste']) {
            $f['wastes'] = $this->rows($headers('waste_documents'), ['id', 'site_id', 'shift_id', 'business_period_id', 'status', 'version', 'posted_by', 'posted_at', 'total_qty',
                'stock_count_id', 'stock_count_version', 'sale_return_id', 'sale_return_version']);
            $f['waste_lines'] = $this->rows($db->table('waste_document_lines')->whereIn('waste_document_id', array_keys($f['wastes'])),
                ['id', 'waste_document_id', 'site_id', 'location_id', 'lot_id', 'product_id', 'condition', 'qty', 'before_qty', 'after_qty', 'reason_id', 'stock_count_line_id', 'sale_return_line_id']);
            $returnIds = $this->values($f['wastes'], 'sale_return_id');
            $f['returns'] = $this->rows($db->table('sale_returns')->whereIn('id', $returnIds),
                ['id', 'sale_id', 'site_id', 'shift_id', 'business_period_id', 'status', 'version', 'posted_by', 'posted_at', 'total_qty']);
            $f['return_lines'] = $this->rows($db->table('sale_return_lines')->whereIn('sale_return_id', $returnIds),
                ['id', 'sale_return_id', 'sale_id', 'sale_item_id', 'site_id', 'location_id', 'lot_id', 'product_id', 'qty', 'condition', 'disposition', 'waste_reason_id']);
            $countIds = $this->values($f['wastes'], 'stock_count_id');
            $f['counts'] = $this->rows($db->table('stock_counts')->whereIn('id', $countIds), ['id', 'site_id', 'shift_id', 'business_period_id', 'status', 'version',
                'approved_version', 'approved_by', 'approved_fingerprint', 'cutoff_fingerprint', 'attachment_ids']);
            $f['count_lines'] = $this->rows($db->table('stock_count_lines')->whereIn('stock_count_id', $countIds), ['id', 'stock_count_id', 'line_no', 'site_id', 'location_id', 'lot_id', 'product_id', 'condition',
                'book_qty', 'book_balance_id', 'book_balance_version', 'actual_qty', 'new_waste_qty', 'expected_qty', 'adjustment_qty', 'waste_reason_id', 'adjustment_reason_id', 'verification_note', 'notes']);
            $f['count_physical'] = $this->rows($db->table('stock_count_physical_lots')->whereIn('stock_count_id', $countIds),
                ['id', 'stock_count_id', 'lot_id', 'excluded_qty', 'observation_manifest', 'physical_qty', 'separation_confirmed']);
            $f['snapshots'] = $this->rows($db->table('shift_close_snapshots')->whereIn('stock_count_id', $countIds),
                ['id', 'site_id', 'shift_id', 'business_period_id', 'stock_count_id', 'stock_count_version', 'closed_by', 'closed_at', 'close_event_ids', 'new_waste_total_qty', 'version']);
        }
        $parentSales = array_unique([...$this->values($f['voids'], 'sale_id'), ...$this->values($f['returns'], 'sale_id')]);
        $f['sales'] += $this->rows($db->table('sales')->whereIn('id', $parentSales), ['id', 'site_id', 'shift_id', 'business_period_id', 'seller_id', 'status', 'version', 'posted_at', 'total_qty']);
        if (count($f['sales']) > self::LIMIT) {
            throw new DomainError('PRODUCT_CATALOG_SOURCE_LIMIT', 'Nguồn số liệu sản phẩm vượt giới hạn 20.000 bản ghi; chưa thể cung cấp tổng đầy đủ.', 422);
        }
        $f['sale_items'] = $this->rows($db->table('sale_items')->whereIn('sale_id', array_keys($f['sales'])), ['id', 'sale_id', 'sale_group_id', 'product_id', 'lot_id', 'qty']);
        $f['sale_groups'] = $this->rows($db->table('sale_groups')->whereIn('sale_id', array_keys($f['sales'])), ['id', 'sale_id', 'product_id', 'total_qty']);
        $types = [...($allowed['received'] ? ['SUPPLIER_RECEIPT'] : []), ...($allowed['sold'] ? ['SALE', 'SALE_VOID'] : []), ...($allowed['waste'] ? ['WASTE'] : [])];
        $sourceIds = ['GOODS_RECEIPT' => array_keys($f['receipts']), 'SALE' => array_keys($f['sales']), 'SALE_CORRECTION' => array_keys($f['voids']),
            'WASTE_DOCUMENT' => array_keys($f['wastes']), 'STOCK_COUNT_WASTE' => array_keys($f['wastes']), 'SALE_RETURN_WASTE' => array_keys($f['wastes']), 'SALE_RETURN' => array_keys($f['returns'])];
        $eventQuery = $db->table('stock_events as e')->where(function (Builder $q) use ($sites, $types, $sourceIds, $at): void {
            $q->where(fn (Builder $q): Builder => $q->whereIn('e.type', $types)->where('e.posted_at', '<=', $at)
                ->whereExists(fn (Builder $m): Builder => $m->selectRaw('1')->from('stock_movements as scoped')->whereColumn('scoped.event_id', 'e.id')->whereIn('scoped.site_id', $sites)));
            foreach ($sourceIds as $type => $ids) {
                if ($ids !== []) {
                    $q->orWhere(fn (Builder $q): Builder => $q->where('e.source_document_type', $type)->whereIn('e.source_document_id', $ids));
                }
            }
        });
        $f['events'] = $this->rows($eventQuery, ['e.id', 'e.type', 'e.source_document_type', 'e.source_document_id', 'e.actor_id', 'e.posted_at', 'e.idempotency_key'], 'e.id');
        $f['movements'] = $this->rows($db->table('stock_movements')->whereIn('event_id', array_keys($f['events'])),
            ['id', 'event_id', 'event_type', 'site_id', 'location_id', 'location_type', 'lot_id', 'condition', 'qty_delta', 'shift_id', 'business_period_id']);
        $lotIds = array_unique([...$this->values($f['sale_items'], 'lot_id'), ...$this->values($f['waste_lines'], 'lot_id'), ...$this->values($f['movements'], 'lot_id')]);
        $f['lots'] = $this->rows($db->table('lots')->where(fn (Builder $q): Builder => $q->whereIn('id', $lotIds)->orWhereIn('origin_receipt_line_id', array_keys($f['receipt_lines']))),
            ['id', 'product_id', 'origin_type', 'origin_receipt_line_id', 'original_qty', 'origin_received_at', 'fifo_at']);
        $f['locations'] = $this->rows($db->table('stock_locations')->whereIn('id', array_unique([...$this->values($f['movements'], 'location_id'), ...$this->values($f['waste_lines'], 'location_id'), ...$this->values($f['return_lines'], 'location_id')])), ['id', 'type', 'site_id']);
        $f['shifts'] = $this->rows($db->table('shifts')->whereIn('id', array_unique([...$this->values($f['sales'], 'shift_id'), ...$this->values($f['wastes'], 'shift_id'), ...$this->values($f['receipts'], 'shift_id')])),
            ['id', 'site_id', 'business_period_id', 'status', 'version']);
        $references = array_unique([...array_keys($f['receipts']), ...array_keys($f['sales']), ...array_keys($f['voids']), ...array_keys($f['wastes']),
            ...array_keys($f['returns']), ...array_keys($f['snapshots']), ...$this->values($f['events'], 'source_document_id')]);
        $claimQuery = $db->table('request_results')->whereIn('result_reference', $references)
            ->whereIn('operation', [...self::RECEIPTS, 'sales.post', 'sales.void', 'sales.return.receive', 'inventory.waste.post', 'shifts.close']);
        $fields = ['id', 'operation', 'request_key', 'actor_user_id', 'site_id', 'result_reference', 'posted_at', 'payload_hash'];
        $fields[] = $db->raw('JSON_TYPE(result_payload) AS payload_type');
        foreach (['document_id', 'status', 'version', 'total_qty', 'stock_event_id', 'shift_id', 'business_period_id', 'site_id', 'plan_id', 'sale_id',
            'affected_qty', 'waste_document_id', 'waste_event_id', 'stock_count_id', 'count_version', 'shift_version'] as $field) {
            $fields[] = $db->raw("JSON_EXTRACT(result_payload, '$.{$field}') AS payload_{$field}");
        }
        $f['claims'] = $this->rows($claimQuery, $fields);
        foreach ($f['claims'] as &$claim) {
            $payload = [];
            foreach (array_keys($claim) as $field) {
                if (str_starts_with($field, 'payload_') && $field !== 'payload_hash' && $field !== 'payload_type') {
                    if ($claim[$field] !== null) {
                        $payload[substr($field, 8)] = json_decode($claim[$field], true, flags: JSON_THROW_ON_ERROR);
                    }
                    unset($claim[$field]);
                }
            }
            $claim['payload'] = $payload;
        }
        unset($claim);

        return $f;
    }

    /** @param array<string,mixed> $header
     * @param  list<array<string,mixed>>  $lines
     * @param  array<string,array<string,array<string,mixed>>>  $facts
     * @return array{event_id:string,visible:bool}
     */
    private function receipt(array $header, array $lines, array $facts, string $asOf): array
    {
        $claim = $this->claim($facts, $header['id'], self::RECEIPTS, $header['site_id'], $header['received_by']);
        $field = $claim['operation'] === 'purchasing.goods-receipt.receive';
        $this->check($header['receipt_channel'] === ($field ? 'FIELD' : 'OFFICE'));
        $this->check($field ? ($header['shift_id'] !== null && $header['business_period_id'] !== null) : ($header['shift_id'] === null && $header['business_period_id'] === null));
        $this->check(($claim['payload']['plan_id'] ?? null) === $header['purchase_plan_id']);
        $expected = [];
        foreach ($lines as $line) {
            $lots = $this->children('lots', 'origin_receipt_line_id', $line['id']);
            $this->check(count($lots) === 1);
            $lot = $lots[0];
            $this->check($lot['origin_type'] === 'SUPPLIER_RECEIPT' && $lot['product_id'] === $line['product_id'] && $line['purchase_plan_id'] === $header['purchase_plan_id']
                && $this->qty($lot['original_qty']) === $this->qty($line['accepted_qty']) && $this->time($lot['origin_received_at']) === $this->time($header['received_at'])
                && $this->time($lot['fifo_at']) === $this->time($header['received_at']));
            $this->bucket($expected, $lot['id'], $line['condition'], $line['accepted_qty']);
        }
        $this->check($this->sum($lines, 'accepted_qty') === $this->qty($header['total_qty']));

        return $this->event($facts, $header, $claim, 'SUPPLIER_RECEIPT', 'GOODS_RECEIPT', $expected, $asOf);
    }

    /** @param array<string,mixed> $header
     * @param  list<array<string,mixed>>  $lines
     * @param  array<string,array<string,array<string,mixed>>>  $facts
     * @return array{event_id:string,visible:bool}
     */
    private function sale(array $header, array $lines, array $facts, string $asOf): array
    {
        $claim = $this->claim($facts, $header['id'], ['sales.post'], $header['site_id'], $header['seller_id']);
        $expected = [];
        foreach ($lines as $line) {
            $group = $facts['sale_groups'][$line['sale_group_id']] ?? null;
            $this->check($group !== null && $group['sale_id'] === $header['id'] && $group['product_id'] === $line['product_id']);
            $this->lot($facts, $line);
            $this->bucket($expected, $line['lot_id'], 'SELLABLE', $line['qty'], true);
        }
        foreach ($this->children('sale_groups', 'sale_id', $header['id']) as $group) {
            $this->check($this->sum($this->children('sale_items', 'sale_group_id', $group['id']), 'qty') === $this->qty($group['total_qty']));
        }
        $this->check($this->sum($lines, 'qty') === $this->qty($header['total_qty']));

        return $this->event($facts, $header, $claim, 'SALE', 'SALE', $expected, $asOf);
    }

    /** @param array<string,mixed> $header
     * @param  list<array<string,mixed>>  $lines
     * @param  array<string,array<string,array<string,mixed>>>  $facts
     * @param  array<string,bool>  $validSales
     * @return array{event_id:string,visible:bool}
     */
    private function void(array $header, array $lines, array $facts, array $validSales, string $asOf): array
    {
        $sale = $facts['sales'][$header['sale_id']] ?? null;
        $this->check($sale !== null && ($validSales[$header['sale_id']] ?? false) && $header['type'] === 'VOID' && (bool) $header['confirmed_not_delivered']);
        $this->check($sale['site_id'] === $header['site_id'] && $sale['shift_id'] === $header['shift_id'] && $sale['business_period_id'] === $header['business_period_id']);
        $this->check(count($this->children('voids', 'sale_id', $sale['id'])) === 1);
        $items = $this->children('sale_items', 'sale_id', $sale['id']);
        $this->check(count($items) === count($lines));
        $seen = [];
        $expected = [];
        foreach ($lines as $line) {
            $item = $facts['sale_items'][$line['sale_item_id']] ?? null;
            $this->check($item !== null && ! isset($seen[$item['id']]) && $line['correction_type'] === 'VOID' && $line['sale_id'] === $sale['id']
                && $line['sale_group_id'] === $item['sale_group_id'] && $line['lot_id'] === $item['lot_id'] && $line['product_id'] === $item['product_id']
                && $this->qty($line['qty']) === $this->qty($item['qty']));
            $seen[$item['id']] = true;
            $this->bucket($expected, $line['lot_id'], 'SELLABLE', $line['qty']);
        }
        $this->check($this->sum($lines, 'qty') === $this->qty($header['affected_qty']) && $this->qty($header['affected_qty']) === $this->qty($sale['total_qty']));
        $claim = $this->claim($facts, $header['id'], ['sales.void'], $header['site_id'], $header['posted_by']);
        $this->check(($claim['payload']['sale_id'] ?? null) === $header['sale_id']);

        return $this->event($facts, $header, $claim, 'SALE_VOID', 'SALE_CORRECTION', $expected, $asOf, $header['id']);
    }

    /** @param array<string,mixed> $header
     * @param  list<array<string,mixed>>  $lines
     * @param  array<string,array<string,array<string,mixed>>>  $facts
     * @param  array<string,bool>  $validSales
     * @return array{event_id:string,visible:bool}
     */
    private function waste(array $header, array $lines, array $facts, array $validSales, string $asOf): array
    {
        $expected = [];
        foreach ($lines as $line) {
            $this->lot($facts, $line);
            $location = $facts['locations'][$line['location_id']] ?? null;
            $this->check($location !== null && $location['type'] === 'SITE' && $location['site_id'] === $header['site_id'] && $line['site_id'] === $header['site_id']
                && BigDecimal::of($this->qty($line['before_qty']))->minus($this->qty($line['qty']))->toScale(3)->__toString() === $this->qty($line['after_qty'])
                && ! BigDecimal::of($this->qty($line['after_qty']))->isNegative());
            $this->bucket($expected, $line['lot_id'], $line['condition'], $line['qty'], true);
        }
        $this->check($this->sum($lines, 'qty') === $this->qty($header['total_qty']));
        if ($header['stock_count_id'] !== null) {
            return $this->countWaste($header, $lines, $expected, $facts, $asOf);
        }
        if ($header['sale_return_id'] !== null) {
            return $this->returnWaste($header, $lines, $expected, $facts, $validSales, $asOf);
        }
        $this->check($header['stock_count_version'] === null && $header['sale_return_version'] === null);
        foreach ($lines as $line) {
            $this->check($line['stock_count_line_id'] === null && $line['sale_return_line_id'] === null);
        }
        $claim = $this->claim($facts, $header['id'], ['inventory.waste.post'], $header['site_id'], $header['posted_by']);

        return $this->event($facts, $header, $claim, 'WASTE', 'WASTE_DOCUMENT', $expected, $asOf);
    }

    /** @param array<string,mixed> $header
     * @param  list<array<string,mixed>>  $lines
     * @param  array<string,string>  $expected
     * @param  array<string,array<string,array<string,mixed>>>  $facts
     * @return array{event_id:string,visible:bool}
     */
    private function countWaste(array $header, array $lines, array $expected, array $facts, string $asOf): array
    {
        $count = $facts['counts'][$header['stock_count_id']] ?? null;
        $snapshots = $this->children('snapshots', 'stock_count_id', $header['stock_count_id']);
        $this->check($count !== null && count($snapshots) === 1 && $header['sale_return_id'] === null && $header['sale_return_version'] === null && $count['status'] === 'POSTED'
            && $count['approved_version'] !== null && (int) $count['version'] === (int) $count['approved_version'] + 1
            && (int) $header['stock_count_version'] === (int) $count['approved_version']);
        $snapshot = $snapshots[0];
        foreach (['site_id', 'shift_id', 'business_period_id'] as $field) {
            $this->check($header[$field] === $count[$field] && $header[$field] === $snapshot[$field]);
        }
        $this->check((int) $snapshot['stock_count_version'] === (int) $count['approved_version'] && $snapshot['closed_by'] === $header['posted_by']
            && $this->qty($snapshot['new_waste_total_qty']) === $this->qty($header['total_qty']));
        $countLines = $this->children('count_lines', 'stock_count_id', $count['id']);
        $this->check($this->countFingerprint($count, $countLines, $facts) === $count['approved_fingerprint']);
        $positive = array_values(array_filter($countLines, fn (array $line): bool => BigDecimal::of($this->qty($line['new_waste_qty']))->isPositive()));
        $this->check(count($positive) === count($lines));
        $seen = [];
        foreach ($lines as $line) {
            $source = $facts['count_lines'][$line['stock_count_line_id']] ?? null;
            $this->check($source !== null && $source['stock_count_id'] === $count['id'] && ! isset($seen[$source['id']]) && $line['sale_return_line_id'] === null);
            foreach (['site_id', 'location_id', 'lot_id', 'product_id', 'condition'] as $field) {
                $this->check($line[$field] === $source[$field]);
            }
            $this->check($this->qty($line['qty']) === $this->qty($source['new_waste_qty']) && $line['reason_id'] === $source['waste_reason_id']
                && $this->qty($line['before_qty']) === $this->qty($source['book_qty']) && $this->qty($line['after_qty']) === $this->qty($source['expected_qty']));
            $seen[$source['id']] = true;
        }
        $claim = $this->claim($facts, $snapshot['id'], ['shifts.close'], $header['site_id'], $header['posted_by'], 'CLOSED');
        $this->check(($claim['payload']['stock_count_id'] ?? null) === $count['id'] && ($claim['payload']['count_version'] ?? null) === (int) $count['version']);
        $events = $this->sourceEvents($facts, 'STOCK_COUNT_WASTE', $header['id']);
        $this->check(count($events) === 1 && in_array($events[0]['id'], $this->json($snapshot['close_event_ids']), true));
        $shift = $facts['shifts'][$header['shift_id']] ?? null;
        $this->check($shift !== null && $shift['status'] === 'CLOSED');

        return $this->event($facts, $header, $claim, 'WASTE', 'STOCK_COUNT_WASTE', $expected, $asOf, $count['id'], $events[0]['id']);
    }

    /** @param array<string,mixed> $header
     * @param  list<array<string,mixed>>  $lines
     * @param  array<string,string>  $expected
     * @param  array<string,array<string,array<string,mixed>>>  $facts
     * @param  array<string,bool>  $validSales
     * @return array{event_id:string,visible:bool}
     */
    private function returnWaste(array $header, array $lines, array $expected, array $facts, array $validSales, string $asOf): array
    {
        $return = $facts['returns'][$header['sale_return_id']] ?? null;
        $this->check($return !== null && $return['status'] === 'POSTED' && (int) $return['version'] === (int) $header['sale_return_version']
            && ($validSales[$return['sale_id']] ?? false) && $header['stock_count_id'] === null && $header['stock_count_version'] === null);
        foreach (['site_id', 'shift_id', 'business_period_id', 'posted_by'] as $field) {
            $this->check($header[$field] === $return[$field]);
        }
        $returnLines = $this->children('return_lines', 'sale_return_id', $return['id']);
        $returnExpected = [];
        $perItem = [];
        foreach ($returnLines as $line) {
            $item = $facts['sale_items'][$line['sale_item_id']] ?? null;
            $location = $facts['locations'][$line['location_id']] ?? null;
            $this->check($item !== null && $item['sale_id'] === $return['sale_id'] && $line['sale_id'] === $return['sale_id'] && $line['site_id'] === $return['site_id']
                && $line['product_id'] === $item['product_id'] && $line['lot_id'] === $item['lot_id'] && BigDecimal::of($this->qty($line['qty']))->isLessThanOrEqualTo($this->qty($item['qty']))
                && in_array($line['disposition'], ['SELLABLE', 'HOLD', 'DESTROY'], true) && $line['condition'] === ($line['disposition'] === 'SELLABLE' ? 'SELLABLE' : 'HOLD')
                && $location !== null && $location['type'] === 'SITE' && $location['site_id'] === $return['site_id']);
            $perItem[$item['id']] = BigDecimal::of($perItem[$item['id']] ?? '0')->plus($this->qty($line['qty']))->toScale(3)->__toString();
            $this->check(BigDecimal::of($perItem[$item['id']])->isLessThanOrEqualTo($this->qty($item['qty'])));
            $this->bucket($returnExpected, $line['lot_id'], $line['condition'], $line['qty']);
        }
        $this->check($this->sum($returnLines, 'qty') === $this->qty($return['total_qty']));
        $claim = $this->claim($facts, $return['id'], ['sales.return.receive'], $header['site_id'], $header['posted_by']);
        $this->check(($claim['payload']['sale_id'] ?? null) === $return['sale_id']);
        $receiptProof = $this->event($facts, $return, $claim, 'SALE_RETURN', 'SALE_RETURN', $returnExpected, $asOf, $return['id']);
        $destroy = array_values(array_filter($returnLines, static fn (array $line): bool => $line['disposition'] === 'DESTROY'));
        $this->check(count($destroy) === count($lines) && ($claim['payload']['waste_document_id'] ?? null) === $header['id']);
        $seen = [];
        foreach ($lines as $line) {
            $source = $facts['return_lines'][$line['sale_return_line_id']] ?? null;
            $this->check($source !== null && $source['sale_return_id'] === $return['id'] && $source['disposition'] === 'DESTROY' && ! isset($seen[$source['id']])
                && $line['condition'] === 'HOLD' && $line['stock_count_line_id'] === null);
            foreach (['site_id', 'location_id', 'lot_id', 'product_id'] as $field) {
                $this->check($line[$field] === $source[$field]);
            }
            $this->check($this->qty($line['qty']) === $this->qty($source['qty']) && $line['reason_id'] === $source['waste_reason_id']);
            $seen[$source['id']] = true;
        }
        $proof = $this->event($facts, $header, $claim, 'WASTE', 'SALE_RETURN_WASTE', $expected, $asOf, $return['id'], $claim['payload']['waste_event_id'] ?? null);
        $this->check($proof['visible'] === $receiptProof['visible']);

        return $proof;
    }

    /** @param array<string,array<string,array<string,mixed>>> $facts
     * @param  array<string,mixed>  $header
     * @param  array<string,mixed>  $claim
     * @param  array<string,string>  $expected
     * @return array{event_id:string,visible:bool}
     */
    private function event(array $facts, array $header, array $claim, string $type, string $source, array $expected, string $asOf, ?string $innerSource = null, ?string $explicitEvent = null): array
    {
        $events = $this->sourceEvents($facts, $source, $header['id']);
        $this->check(count($events) === 1 && $header['status'] === 'POSTED' && (int) $header['version'] === 1 && ($claim['payload']['version'] ?? null) === 1 && $expected !== []);
        $event = $events[0];
        $eventId = $explicitEvent ?? ($claim['payload']['stock_event_id'] ?? null);
        $this->check($event['id'] === $eventId && $event['type'] === $type && $event['actor_id'] === $claim['actor_user_id']);
        $key = $innerSource === null ? $claim['request_key'] : hash('sha256', $claim['operation'].'|'.$claim['request_key'].'|'.$innerSource);
        $this->check($event['idempotency_key'] === hash('sha256', $type.'|'.$key));
        foreach (['shift_id', 'business_period_id'] as $field) {
            $this->check(array_key_exists($field, $claim['payload']) && $claim['payload'][$field] === $header[$field]);
        }
        if ($header['shift_id'] !== null) {
            $shift = $facts['shifts'][$header['shift_id']] ?? null;
            $this->check($shift !== null && $shift['site_id'] === $header['site_id'] && $shift['business_period_id'] === $header['business_period_id']);
        }
        $this->check($this->time($header['posted_at']) <= $this->time($claim['posted_at']) && $this->time($event['posted_at']) <= $this->time($claim['posted_at']));
        $payloadQty = $type === 'SALE_VOID' ? ($claim['payload']['affected_qty'] ?? null) : ($claim['payload']['total_qty'] ?? null);
        if ($source !== 'STOCK_COUNT_WASTE' && $source !== 'SALE_RETURN_WASTE') {
            $this->check($this->qty($payloadQty) === $this->qty($header[$type === 'SALE_VOID' ? 'affected_qty' : 'total_qty']));
        }
        $actual = [];
        foreach ($this->children('movements', 'event_id', $event['id']) as $movement) {
            $location = $facts['locations'][$movement['location_id']] ?? null;
            $this->check($movement['event_type'] === $type && $movement['site_id'] === $header['site_id'] && $movement['location_type'] === 'SITE'
                && $location !== null && $location['type'] === 'SITE' && $location['site_id'] === $header['site_id']
                && $movement['shift_id'] === $header['shift_id'] && $movement['business_period_id'] === $header['business_period_id']);
            $bucket = $movement['lot_id'].'|'.$movement['condition'];
            $actual[$bucket] = BigDecimal::of($actual[$bucket] ?? '0')->plus($this->qty($movement['qty_delta']))->toScale(3)->__toString();
        }
        ksort($actual, SORT_STRING);
        ksort($expected, SORT_STRING);
        $this->check($actual === $expected);

        return ['event_id' => $event['id'], 'visible' => $this->time($claim['posted_at']) <= $this->time($asOf)];
    }

    /** @param array<string,array<string,array<string,mixed>>> $facts
     * @param  list<string>  $operations
     * @return array<string,mixed>
     */
    private function claim(array $facts, string $reference, array $operations, string $site, string $actor, string $status = 'POSTED'): array
    {
        $claims = array_values(array_filter($this->children('claims', 'result_reference', $reference), static fn (array $claim): bool => in_array($claim['operation'], $operations, true)));
        $this->check(count($claims) === 1);
        $claim = $claims[0];
        $this->check($claim['posted_at'] !== null && $claim['site_id'] === $site && $claim['actor_user_id'] === $actor && $claim['payload_type'] === 'OBJECT'
            && ($claim['payload']['document_id'] ?? null) === $reference && ($claim['payload']['status'] ?? null) === $status
            && is_int($claim['payload']['version'] ?? null) && $claim['payload']['version'] >= 1);

        return $claim;
    }

    /** @param array<string,mixed> $count
     * @param  list<array<string,mixed>>  $lines
     * @param  array<string,array<string,array<string,mixed>>>  $facts
     */
    private function countFingerprint(array $count, array $lines, array $facts): string
    {
        usort($lines, static fn (array $a, array $b): int => $a['line_no'] <=> $b['line_no']);
        $rows = array_map(static fn (array $line): array => array_intersect_key($line, array_flip(['id', 'line_no', 'lot_id', 'condition', 'book_qty', 'book_balance_id', 'book_balance_version',
            'actual_qty', 'new_waste_qty', 'waste_reason_id', 'adjustment_reason_id', 'verification_note', 'notes'])), $lines);
        $payload = ['cutoff_fingerprint' => $count['cutoff_fingerprint'], 'lines' => $rows, 'attachment_ids' => $this->json($count['attachment_ids'])];
        $physical = $this->children('count_physical', 'stock_count_id', $count['id']);
        usort($physical, static fn (array $a, array $b): int => strcmp($a['lot_id'], $b['lot_id']));
        if ($physical !== []) {
            $payload['physical_lots'] = array_map(fn (array $row): array => ['id' => $row['id'], 'lot_id' => $row['lot_id'], 'excluded_qty' => $row['excluded_qty'],
                'observation_manifest' => $this->json($row['observation_manifest']), 'physical_qty' => $row['physical_qty'], 'separation_confirmed' => (bool) $row['separation_confirmed']], $physical);
        }

        return $this->canonical->hash($payload);
    }

    /** @param array<string,array<string,array<string,mixed>>> $facts
     * @return list<array<string,mixed>>
     */
    private function sourceEvents(array $facts, string $type, string $id): array
    {
        return $this->eventsBySource[$type.'|'.$id] ?? [];
    }

    /** @param array<string,mixed> $metric
     * @param  list<array<string,mixed>>  $lines
     */
    private function add(array &$metric, array $lines, string $field, bool $negative): void
    {
        foreach ($lines as $line) {
            $qty = BigDecimal::of($this->qty($line[$field]));
            if ($negative) {
                $qty = $qty->negated();
            }
            $metric['products'][$line['product_id']] = BigDecimal::of($metric['products'][$line['product_id']] ?? '0')->plus($qty)->toScale(3)->__toString();
            $metric['qty'] = BigDecimal::of($metric['qty'])->plus($qty)->toScale(3)->__toString();
        }
    }

    /** @param array<string,mixed> $metric
     * @param  list<array<string,mixed>>  $lines
     * @param  list<array<string,mixed>>  $events
     * @param  array<string,array<string,array<string,mixed>>>  $facts
     */
    private function invalidate(array &$metric, array $lines, array $events, array $facts): void
    {
        $products = array_column($lines, 'product_id');
        foreach ($events as $event) {
            foreach ($this->children('movements', 'event_id', $event['id']) as $movement) {
                $product = $facts['lots'][$movement['lot_id']]['product_id'] ?? null;
                if ($product !== null) {
                    $products[] = $product;
                }
            }
        }
        if ($products === []) {
            $metric['invalid_all'] = true;
        }
        foreach ($products as $product) {
            $metric['invalid_products'][$product] = true;
        }
    }

    /** @param array<string,array<string,array<string,mixed>>> $facts
     * @param  array<string,mixed>  $line
     */
    private function lot(array $facts, array $line): void
    {
        $lot = $facts['lots'][$line['lot_id']] ?? null;
        $this->check($lot !== null && $lot['product_id'] === $line['product_id']);
    }

    /** @param array<string,string> $buckets */
    private function bucket(array &$buckets, string $lot, string $condition, mixed $value, bool $negative = false): void
    {
        $qty = BigDecimal::of($this->qty($value));
        $this->check($qty->isPositive() && in_array($condition, ['SELLABLE', 'HOLD'], true));
        if ($negative) {
            $qty = $qty->negated();
        }
        $key = $lot.'|'.$condition;
        $buckets[$key] = BigDecimal::of($buckets[$key] ?? '0')->plus($qty)->toScale(3)->__toString();
    }

    /** @param list<array<string,mixed>> $rows */
    private function sum(array $rows, string $field): string
    {
        $this->check($rows !== []);
        $sum = BigDecimal::zero();
        foreach ($rows as $row) {
            $sum = $sum->plus($this->qty($row[$field]));
        }

        return $sum->toScale(3)->__toString();
    }

    private function qty(mixed $value): string
    {
        $this->check(is_string($value) && preg_match('/\A-?[0-9]+(?:\.[0-9]{1,3})?\z/D', $value) === 1);

        return BigDecimal::of($value)->toScale(3)->__toString();
    }

    private function time(mixed $value): string
    {
        $this->check(is_string($value) && $value !== '');

        return CarbonImmutable::parse($value, 'UTC')->utc()->format('Y-m-d H:i:s.u');
    }

    /** @return array<array-key,mixed> */
    private function json(mixed $value): array
    {
        $decoded = is_string($value) ? json_decode($value, true, flags: JSON_THROW_ON_ERROR) : $value;
        $this->check(is_array($decoded));

        return $decoded;
    }

    private function check(bool $condition): void
    {
        if (! $condition) {
            throw new UnexpectedValueException('Native product activity proof does not match its quantity source.');
        }
    }

    /** @param array<string,array<string,array<string,mixed>>> $facts */
    private function index(array $facts): void
    {
        $this->byParent = [];
        $this->eventsBySource = [];
        foreach (['receipt_lines' => ['goods_receipt_id'], 'sale_items' => ['sale_id', 'sale_group_id'], 'sale_groups' => ['sale_id'],
            'voids' => ['sale_id'], 'void_lines' => ['sale_correction_id'], 'waste_lines' => ['waste_document_id'],
            'return_lines' => ['sale_return_id'], 'snapshots' => ['stock_count_id'], 'count_lines' => ['stock_count_id'],
            'count_physical' => ['stock_count_id'], 'movements' => ['event_id'], 'claims' => ['result_reference'], 'lots' => ['origin_receipt_line_id']] as $table => $fields) {
            foreach ($facts[$table] as $row) {
                foreach ($fields as $field) {
                    if (is_string($row[$field])) {
                        $this->byParent[$table.':'.$field][$row[$field]][] = $row;
                    }
                }
            }
        }
        foreach ($facts['events'] as $event) {
            $this->eventsBySource[$event['source_document_type'].'|'.$event['source_document_id']][] = $event;
        }
    }

    /** @return list<array<string,mixed>> */
    private function children(string $table, string $field, string $id): array
    {
        return $this->byParent[$table.':'.$field][$id] ?? [];
    }

    /** @param array<string,array<string,mixed>> $rows
     * @return list<string>
     */
    private function values(array $rows, string $field): array
    {
        return array_values(array_unique(array_filter(array_column($rows, $field), static fn (mixed $value): bool => is_string($value) && $value !== '')));
    }

    /** @param list<string|Expression> $columns
     * @return array<string,array<string,mixed>>
     */
    private function rows(Builder $query, array $columns, string $idColumn = 'id'): array
    {
        $rows = $query->orderBy($idColumn)->limit(self::LIMIT + 1)->get($columns);
        if ($rows->count() > self::LIMIT) {
            throw new DomainError('PRODUCT_CATALOG_SOURCE_LIMIT', 'Nguồn số liệu sản phẩm vượt giới hạn 20.000 bản ghi; chưa thể cung cấp tổng đầy đủ.', 422);
        }

        return $rows->map(static fn ($row): array => (array) $row)->keyBy('id')->all();
    }
}
