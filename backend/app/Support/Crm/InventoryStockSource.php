<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Support\Errors\DomainError;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use stdClass;

/** Read-only, complete SITE balance/ledger reconciliation; historical source kinds remain readable. */
final readonly class InventoryStockSource
{
    public const int LIMIT = 20000;

    /**
     * @param  list<string>  $siteIds
     * @return array{balances:list<array<string,mixed>>,movements:list<array<string,mixed>>,lots:list<array<string,mixed>>,products:list<array<string,mixed>>,sites:list<array<string,mixed>>}
     */
    public function capture(Connection $db, array $siteIds, ?string $productId): array
    {
        $balances = $db->table('stock_balances as b')->join('stock_locations as location', 'location.id', '=', 'b.location_id')
            ->join('lots as lot', 'lot.id', '=', 'b.lot_id')->where('location.type', 'SITE')->whereIn('location.site_id', $siteIds)
            ->when($productId !== null, static fn (Builder $q): Builder => $q->where('lot.product_id', $productId));
        $movements = $db->table('stock_movements as m')->join('stock_locations as location', 'location.id', '=', 'm.location_id')
            ->join('stock_events as event', 'event.id', '=', 'm.event_id')->join('lots as lot', 'lot.id', '=', 'm.lot_id')
            ->where('m.location_type', 'SITE')->whereIn('m.site_id', $siteIds)
            ->when($productId !== null, static fn (Builder $q): Builder => $q->where('lot.product_id', $productId));
        // Bound the complete inputs before materializing them. Neither pagination
        // nor positive-only presentation may conceal a mismatching zero key.
        $this->bounded($db, clone $balances);
        $this->bounded($db, clone $movements);
        $balanceRows = array_values($balances->orderBy('b.id')->get(['b.id', 'b.location_id', 'location.site_id', 'b.lot_id', 'b.condition', 'b.qty', 'b.version', 'b.updated_at'])
            ->map(static fn (stdClass $row): array => ['id' => (string) $row->id, 'location_id' => (string) $row->location_id,
                'site_id' => (string) $row->site_id, 'lot_id' => (string) $row->lot_id, 'condition' => (string) $row->condition,
                'qty' => self::quantity((string) $row->qty), 'version' => (int) $row->version, 'updated_at' => self::instant($row->updated_at)])->all());
        $movementRows = array_values($movements->orderBy('m.id')->get(['m.id', 'm.event_id', 'm.event_type', 'm.line_no', 'm.location_id', 'm.location_type',
            'm.site_id', 'location.site_id as location_site_id', 'location.type as actual_location_type', 'm.lot_id', 'm.condition', 'm.qty_delta',
            'event.type', 'event.posted_at'])
            ->map(static fn (stdClass $row): array => ['id' => (string) $row->id, 'event_id' => (string) $row->event_id,
                'event_type' => (string) $row->event_type, 'line_no' => (int) $row->line_no, 'location_id' => (string) $row->location_id,
                'location_type' => (string) $row->location_type, 'site_id' => (string) $row->site_id,
                'location_site_id' => $row->location_site_id, 'actual_location_type' => (string) $row->actual_location_type,
                'lot_id' => (string) $row->lot_id, 'condition' => (string) $row->condition, 'qty_delta' => self::quantity((string) $row->qty_delta),
                'type' => (string) $row->type, 'posted_at' => self::instant($row->posted_at)])->all());
        $this->reconcile($balanceRows, $movementRows);

        $lotIds = array_values(array_unique(array_merge(array_column($balanceRows, 'lot_id'), array_column($movementRows, 'lot_id'))));
        $lotQuery = $db->table('lots')->whereIn('id', $lotIds);
        $this->bounded($db, clone $lotQuery);
        $lots = $lotQuery->orderBy('id')->get(['id', 'product_id', 'lot_code', 'origin_received_at', 'fifo_at', 'fifo_date_estimated'])
            ->map(static fn (stdClass $lot): array => ['id' => (string) $lot->id, 'product_id' => (string) $lot->product_id,
                'lot_code' => (string) $lot->lot_code, 'origin_received_at' => self::instant($lot->origin_received_at),
                'fifo_at' => self::instant($lot->fifo_at), 'fifo_date_estimated' => (bool) $lot->fifo_date_estimated])->all();
        if (count($lots) !== count($lotIds)) {
            $this->inconsistent();
        }
        $productIds = array_values(array_unique(array_column($lots, 'product_id')));
        $productQuery = $db->table('products')->whereIn('id', $productIds);
        $siteQuery = $db->table('sites')->whereIn('id', $siteIds);
        $this->bounded($db, clone $productQuery);
        $this->bounded($db, clone $siteQuery);
        $products = $productQuery->orderBy('id')->get(['id', 'code', 'name'])->map(static fn (stdClass $row): array => (array) $row)->all();
        $sites = $siteQuery->orderBy('id')->get(['id', 'code', 'name'])->map(static fn (stdClass $row): array => (array) $row)->all();
        if (count($products) !== count($productIds) || count($sites) !== count($siteIds)) {
            $this->inconsistent();
        }

        return ['balances' => $balanceRows, 'movements' => $movementRows, 'lots' => array_values($lots),
            'products' => array_values($products), 'sites' => array_values($sites)];
    }

    /** @param list<array<string,mixed>> $balances
     * @param  list<array<string,mixed>>  $movements
     */
    private function reconcile(array $balances, array $movements): void
    {
        $cache = [];
        foreach ($balances as $balance) {
            if (! in_array($balance['condition'], ['SELLABLE', 'HOLD'], true) || BigDecimal::of($balance['qty'])->isNegative()) {
                $this->inconsistent();
            }
            $key = $balance['location_id'].'|'.$balance['lot_id'].'|'.$balance['condition'];
            if (isset($cache[$key])) {
                $this->inconsistent();
            }
            $cache[$key] = $balance['qty'];
        }
        $ledger = [];
        foreach ($movements as $movement) {
            if ($movement['site_id'] !== $movement['location_site_id'] || $movement['location_type'] !== 'SITE'
                || $movement['actual_location_type'] !== 'SITE' || $movement['event_type'] !== $movement['type']
                || ! in_array($movement['condition'], ['SELLABLE', 'HOLD'], true) || BigDecimal::of($movement['qty_delta'])->isZero()) {
                $this->inconsistent();
            }
            $key = $movement['location_id'].'|'.$movement['lot_id'].'|'.$movement['condition'];
            $ledger[$key] = (string) BigDecimal::of($ledger[$key] ?? '0.000')->plus($movement['qty_delta'])->toScale(3);
        }
        if (count($cache) !== count($ledger)) {
            $this->inconsistent();
        }
        foreach ($ledger as $key => $quantity) {
            if (! isset($cache[$key]) || BigDecimal::of($quantity)->isNegative() || ! BigDecimal::of($quantity)->isEqualTo($cache[$key])) {
                $this->inconsistent();
            }
        }
    }

    private function bounded(Connection $db, Builder $query): void
    {
        if ($db->query()->fromSub($query->selectRaw('1 as inventory_source_row')->limit(self::LIMIT + 1), 'inventory_source_limit')->count() > self::LIMIT) {
            throw new DomainError('INVENTORY_STOCK_SOURCE_LIMIT', 'Nguồn tồn kho vượt giới hạn 20.000 bản ghi; chưa thể cung cấp tổng đầy đủ. Hãy thu hẹp sạp hoặc sản phẩm.', 422);
        }
    }

    private function inconsistent(): never
    {
        throw new DomainError('INVENTORY_STOCK_SOURCE_INCONSISTENT', 'Số dư tồn kho chưa khớp đầy đủ với sổ kho tại sạp. Vui lòng đối chiếu nguồn trước khi tiếp tục.', 409);
    }

    private static function quantity(string $value): string
    {
        return (string) BigDecimal::of($value)->toScale(3);
    }

    private static function instant(?string $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value, 'UTC')->format('Y-m-d\TH:i:s.u\Z');
    }
}
