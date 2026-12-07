<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use Brick\Math\BigDecimal;
use DateTimeZone;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;

/** ST-008: current SITE stock by product/site with complete positive FIFO detail. */
final readonly class InventoryStockReadModel
{
    public const string BASIS = 'CURRENT_SITE_STOCK';

    public function __construct(private InventoryStockAccess $access, private ReadSnapshot $snapshot,
        private InventoryStockSource $source, private Clock $clock, private CanonicalPayload $canonical) {}

    /**
     * @param  array{product_id:?string,site_id:?string,page:int,detail_product_id:?string,detail_site_id:?string}  $filters
     * @return array<string,mixed>
     */
    public function read(User $actor, array $filters, bool $forExport = false): array
    {
        $scope = $this->access->scope($actor, $filters['site_id']);
        $result = $this->snapshot->run(function (Connection $db) use ($actor, $scope, $filters, $forExport): array {
            $asOf = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
            // Product selection is authorized in the actor's complete read scope,
            // while quantities below use only the selected site. An entitled
            // product/site combination with no stock is a legitimate empty list.
            $selectedProduct = $filters['product_id'] === null ? null : $db->table('products as p')->where('p.id', $filters['product_id'])
                ->whereExists(static fn (Builder $q): Builder => $q->selectRaw('1')->from('stock_balances as selector_b')
                    ->join('stock_locations as selector_location', 'selector_location.id', '=', 'selector_b.location_id')
                    ->join('lots as selector_lot', 'selector_lot.id', '=', 'selector_b.lot_id')->whereColumn('selector_lot.product_id', 'p.id')
                    ->where('selector_location.type', 'SITE')->whereIn('selector_location.site_id', $scope['all_site_ids']))
                ->first(['p.id', 'p.code', 'p.name']);
            abort_if($filters['product_id'] !== null && $selectedProduct === null, 404);
            $facts = $this->source->capture($db, $scope['site_ids'], $filters['product_id']);
            $sites = array_column($facts['sites'], null, 'id');
            $products = array_column($facts['products'], null, 'id');
            $lots = array_column($facts['lots'], null, 'id');
            $groups = [];
            $latest = [];
            foreach ($facts['movements'] as $movement) {
                $key = $movement['site_id'].'|'.$movement['lot_id'].'|'.$movement['condition'];
                $order = [$movement['posted_at'], $movement['event_id'], $movement['line_no'], $movement['id']];
                if (! isset($latest[$key]) || $order > $latest[$key]['order']) {
                    $latest[$key] = ['order' => $order, 'row' => ['id' => $movement['id'], 'event_id' => $movement['event_id'],
                        'type' => $movement['type'], 'label' => $this->movementLabel($movement['type'], $movement['condition'], $movement['qty_delta']),
                        'qty_delta' => $movement['qty_delta'], 'posted_at' => $movement['posted_at']]];
                }
            }
            $positive = [];
            $distinctLots = [];
            $holdLots = [];
            foreach ($facts['balances'] as $balance) {
                if (! BigDecimal::of($balance['qty'])->isPositive()) {
                    continue;
                }
                $lot = $lots[$balance['lot_id']];
                $key = $balance['site_id'].'|'.$lot['product_id'];
                $group = $groups[$key] ?? ['product' => $products[$lot['product_id']], 'site' => $sites[$balance['site_id']],
                    'lot_count' => 0, 'sellable_qty' => '0.000', 'hold_qty' => '0.000', 'qty' => '0.000', '_lots' => [],
                    'permissions' => ['adjust' => in_array($balance['site_id'], $scope['adjust_site_ids'], true)]];
                $field = $balance['condition'] === 'HOLD' ? 'hold_qty' : 'sellable_qty';
                $group[$field] = $this->plus($group[$field], $balance['qty']);
                $group['qty'] = $this->plus($group['qty'], $balance['qty']);
                $group['_lots'][$balance['lot_id']] = true;
                $groups[$key] = $group;
                $lotKey = $balance['site_id'].'|'.$balance['lot_id'];
                $distinctLots[$lotKey] = true;
                if ($balance['condition'] === 'HOLD') {
                    $holdLots[$lotKey] = true;
                }
                $detailKey = $balance['site_id'].'|'.$balance['lot_id'].'|'.$balance['condition'];
                $positive[$key][] = ['lot' => array_diff_key($lot, ['product_id' => true]), 'condition' => $balance['condition'],
                    'qty' => $balance['qty'], 'latest_movement' => $latest[$detailKey]['row'] ?? null];
            }
            $rows = [];
            $summary = ['qty' => '0.000', 'sellable_qty' => '0.000', 'hold_qty' => '0.000',
                'lot_count' => count($distinctLots), 'hold_lot_count' => count($holdLots)];
            foreach ($groups as $group) {
                $group['lot_count'] = count($group['_lots']);
                unset($group['_lots']);
                $rows[] = $group;
                foreach (['qty', 'sellable_qty', 'hold_qty'] as $field) {
                    $summary[$field] = $this->plus($summary[$field], $group[$field]);
                }
            }
            usort($rows, static fn (array $a, array $b): int => [$a['product']['code'], $a['product']['id'], $a['site']['code'], $a['site']['id']]
                <=> [$b['product']['code'], $b['product']['id'], $b['site']['code'], $b['site']['id']]);
            $total = count($rows);
            $last = max(1, (int) ceil($total / 4));
            $page = min($filters['page'], $last);
            $pageRows = array_slice($rows, ($page - 1) * 4, 4);
            $selected = null;
            if ($filters['detail_product_id'] !== null || $filters['detail_site_id'] !== null) {
                foreach ($pageRows as $row) {
                    if ($row['product']['id'] === $filters['detail_product_id'] && $row['site']['id'] === $filters['detail_site_id']) {
                        $selected = $row;
                        break;
                    }
                }
                abort_if($selected === null, 404);
            } else {
                $selected = $pageRows[0] ?? null;
            }
            $detail = null;
            if ($selected !== null) {
                $detailRows = $positive[$selected['site']['id'].'|'.$selected['product']['id']];
                usort($detailRows, static fn (array $a, array $b): int => [$a['lot']['fifo_at'], $a['lot']['id'], $a['condition']]
                    <=> [$b['lot']['fifo_at'], $b['lot']['id'], $b['condition']]);
                $detail = ['product' => $selected['product'], 'site' => $selected['site'], 'rows' => $detailRows,
                    'total' => count($detailRows), 'permissions' => $selected['permissions']];
            }
            $selectedSite = $scope['selected_site_id'] === null ? null : ($sites[$scope['selected_site_id']] ?? null);
            $semantics = [
                'stock' => 'Tồn hiện tại tại các sạp được phân quyền, đối chiếu đủ số dư với sổ kho trong cùng ảnh chụp chỉ đọc. Không gồm hàng đang chuyển. Tổng theo hai bộ lọc, trước phân trang.',
                'lot_count' => 'Đếm lô có lượng dương theo từng sạp; cùng lô có cả bán được và tạm giữ chỉ tính một lần tại sạp đó. Lô tạm giữ là lô có lượng HOLD dương.',
                'detail' => 'Tất cả dòng lô và tình trạng còn lượng dương của đúng sản phẩm tại sạp đã chọn, xếp FIFO. Ngày nhận gốc để trống khi nguồn không có; phát sinh cuối là dòng sổ kho cùng sạp, lô và tình trạng.',
            ];
            $public = ['as_of' => $asOf, 'captured_at' => $asOf, 'basis' => self::BASIS,
                'filters' => [...$filters, 'page' => $page], 'capabilities' => ['adjust' => $scope['adjust_site_ids'] !== []],
                'scope' => ['site_ids' => $scope['site_ids'], 'selected_site' => $this->option($selectedSite),
                    'selected_product' => $this->option($selectedProduct === null ? null : (array) $selectedProduct), 'label' => 'Tồn tại '.count($scope['site_ids']).' sạp được phân quyền'],
                'summary' => $summary, 'stocks' => ['rows' => $pageRows,
                    'pagination' => ['page' => $page, 'last_page' => $last, 'total' => $total, 'per_page' => 4]],
                'detail' => $detail, 'semantics' => $semantics];
            $public['source_fingerprint'] = hash_hmac('sha256', $this->canonical->hash([
                'actor_id' => $actor->id, 'scope' => $scope, 'basis' => self::BASIS, 'product_id' => $filters['product_id'],
                'site_id' => $filters['site_id'], 'selected_product' => $selectedProduct === null ? null : (array) $selectedProduct,
                'facts' => $facts, 'semantics' => $semantics,
            ]), (string) config('app.key'));
            if ($forExport) {
                $public['_export_rows'] = $rows;
                $public['_access_scope'] = $scope;
            }

            return $public;
        });
        $this->access->assertCurrent($actor, $scope);

        return $result;
    }

    /** @param array<string,mixed>|null $row
     * @return array{id:string,label:string}|null
     */
    private function option(?array $row): ?array
    {
        return $row === null ? null : ['id' => (string) $row['id'], 'label' => $row['code'].' · '.$row['name']];
    }

    private function plus(string $a, string $b): string
    {
        return (string) BigDecimal::of($a)->plus($b)->toScale(3);
    }

    private function movementLabel(string $type, string $condition, string $quantity): string
    {
        if ($type === 'SALE') {
            return 'Xuất bán '.$this->quantityLabel($quantity, true).' kg';
        }
        if ($type === 'SALE_RETURN') {
            return 'Trả hàng nhập '.$condition;
        }
        $label = match ($type) {
            'OPENING' => 'Ghi tồn đầu', 'SUPPLIER_RECEIPT' => 'Nhận từ nhà cung cấp',
            'SALE_VOID' => 'Đảo hàng đơn hủy', 'WASTE' => 'Ghi hao hụt',
            'COUNT_ADJUSTMENT' => 'Điều chỉnh kiểm kê', 'COUNT_COMPENSATION' => 'Bù kiểm kê',
            'ADMIN_STOCK_ADJUSTMENT' => 'Điều chỉnh tồn', 'CONDITION_CHANGE' => 'Đổi tình trạng',
            'TRANSFER_DISPATCH' => 'Xuất điều chuyển (lịch sử)', 'TRANSFER_RECEIPT' => 'Nhận điều chuyển (lịch sử)',
            'TRANSFER_RETURN_RECEIPT' => 'Nhận trả điều chuyển (lịch sử)',
            'TRANSFER_ADDITIONAL_DISPATCH' => 'Xuất bù điều chuyển (lịch sử)', 'TRANSFER_ADDITIONAL_RECEIPT' => 'Nhận bù điều chuyển (lịch sử)',
            default => 'Biến động kho',
        };

        return $label.' '.$this->quantityLabel($quantity).' kg';
    }

    private function quantityLabel(string $quantity, bool $absolute = false): string
    {
        $number = BigDecimal::of($quantity)->toScale(3);
        [$whole, $fraction] = explode('.', (string) $number->abs());
        $sign = $absolute || $number->isZero() ? '' : ($number->isNegative() ? '-' : '+');

        return $sign.(preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $whole) ?? $whole).','.$fraction;
    }
}
