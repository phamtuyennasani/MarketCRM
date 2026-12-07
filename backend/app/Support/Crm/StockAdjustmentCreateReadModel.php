<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Support\Clock\Clock;
use App\Support\Errors\DomainError;
use Brick\Math\BigDecimal;
use DateTimeZone;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use stdClass;

/** Current lot/condition baselines for manual allocation, never a posting preview token. */
final readonly class StockAdjustmentCreateReadModel
{
    public const int LIMIT = 20000;

    public function __construct(private StockAdjustmentCreateAccess $access, private ReadSnapshot $snapshots,
        private InventoryStockSource $source, private Clock $clock) {}

    /** @param array{site_id:?string,product_id:?string,condition:string,lot_id:?string} $filters
     * @return array<string,mixed>
     */
    public function page(User $actor, array $filters): array
    {
        $scope = $this->access->scope($actor, $filters['site_id']);
        $result = $this->snapshots->run(function (Connection $db) use ($scope, $filters): array {
            $query = $db->table('sites')->whereIn('id', $scope['site_ids'])->where('is_active', true);
            $this->bounded($db, clone $query);
            $sites = $query->orderBy('code')->orderBy('id')->get(['id', 'code', 'name'])->map(fn (stdClass $row): array => [
                ...$this->option($row), 'label' => $this->siteLabel($row, $scope['states'][$row->id]['block_code']), ...$scope['states'][$row->id],
            ])->all();
            abort_if($sites === [], 403);
            $ready = collect($sites)->firstWhere('can_post', true);
            $siteId = $filters['site_id'] ?? ($ready['id'] ?? $sites[0]['id']);
            if ($filters['product_id'] !== null) {
                $product = $this->relatedProducts($db, $siteId)->where('products.id', $filters['product_id'])->first(['products.id']);
                abort_if($product === null, 404);
            }
            if ($filters['lot_id'] !== null) {
                $lot = $db->table('lots')->where('id', $filters['lot_id'])->where('product_id', $filters['product_id'])
                    ->where(fn (Builder $query): Builder => $this->relatedLot($query, $siteId, 'lots.id'))->exists();
                abort_unless($lot, 404);
            }

            return ['sites' => $sites, 'initialSiteId' => $siteId, 'initialProductId' => $filters['product_id'],
                'initialCondition' => $filters['condition'], 'initialLotId' => $filters['lot_id']];
        });
        $this->access->assertCurrent($actor, $scope);

        return [...$result, ...$this->access->pagePermissions($actor)];
    }

    /** @return array<string,mixed> */
    public function options(User $actor, string $siteId, ?string $productId = null): array
    {
        $scope = $this->access->scope($actor, $siteId);
        $result = $this->snapshots->run(function (Connection $db) use ($scope, $siteId, $productId): array {
            $site = $this->site($db, $siteId, $scope['states'][$siteId]['block_code']);
            $selected = $productId === null ? null : $this->relatedProducts($db, $siteId)->where('products.id', $productId)->first(['products.id', 'products.code', 'products.name']);
            abort_if($productId !== null && $selected === null, 404);

            return ['as_of' => $this->asOf(), 'site' => $site, ...$scope['states'][$siteId],
                'selected_product' => $selected === null ? null : $this->option($selected), 'conditions' => ['SELLABLE', 'HOLD'],
                'limits' => ['lines' => 200, 'qty_scale' => 3, 'qty_integer_digits' => 15, 'source_basis' => 500,
                    'reason_text' => 500, 'notes' => 5000, 'source_rows' => self::LIMIT]];
        });
        $this->access->assertCurrent($actor, $scope);

        return $result;
    }

    /** @param array{site_id:string,search:string,page:int,per_page:int} $filters
     * @return array<string,mixed>
     */
    public function lookup(User $actor, array $filters, bool $reasons): array
    {
        $scope = $this->access->scope($actor, $filters['site_id']);
        $result = $this->snapshots->run(function (Connection $db) use ($filters, $reasons): array {
            // The native writer permits a known ADJUSTMENT reason without a
            // global catalog grant. This narrowly scoped chooser uses that same
            // capability; unrelated catalog data is never returned.
            $query = $reasons ? $db->table('reasons')->where('type', 'ADJUSTMENT')->where('is_active', true)
                : $this->relatedProducts($db, $filters['site_id']);
            if ($filters['search'] !== '') {
                $needle = '%'.strtr($filters['search'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                $table = $reasons ? 'reasons' : 'products';
                $query->where(static fn (Builder $q): Builder => $q->whereRaw("CONVERT({$table}.code USING utf8mb4) LIKE ? ESCAPE '!'", [$needle])
                    ->orWhereRaw("{$table}.name LIKE ? ESCAPE '!'", [$needle]));
            }
            $total = $query->count();
            $last = max(1, (int) ceil($total / 20));
            $page = min($filters['page'], $last);
            $rows = $query->orderBy('code')->orderBy('id')->offset(($page - 1) * 20)->limit(20)->get(['id', 'name']);

            return ['data' => $rows->map(static fn (stdClass $row): array => ['id' => (string) $row->id, 'label' => (string) $row->name])->all(),
                'pagination' => ['page' => $page, 'last_page' => $last, 'total' => $total, 'per_page' => 20]];
        });
        $this->access->assertCurrent($actor, $scope);

        return $result;
    }

    /** @return array<string,mixed> */
    public function snapshot(User $actor, string $siteId, string $productId, string $condition): array
    {
        $scope = $this->access->scope($actor, $siteId);
        try {
            $result = $this->snapshots->run(function (Connection $db) use ($actor, $scope, $siteId, $productId, $condition): array {
                $product = $this->relatedProducts($db, $siteId)->where('products.id', $productId)->first(['products.id', 'products.code', 'products.name']);
                abort_if($product === null, 404);
                // Capture accepts this existing transaction. Calling the public
                // InventoryQuery here would incorrectly nest ReadSnapshot.
                $facts = $this->source->capture($db, [$siteId], $productId);
                $balances = [];
                foreach ($facts['balances'] as $balance) {
                    $balances[$balance['lot_id'].'|'.$balance['condition']] = $balance;
                }
                usort($facts['lots'], static fn (array $a, array $b): int => [$a['fifo_at'], $a['id']] <=> [$b['fifo_at'], $b['id']]);
                $lots = [];
                $total = BigDecimal::zero()->toScale(3);
                foreach ($facts['lots'] as $lot) {
                    $balance = $balances[$lot['id'].'|'.$condition] ?? null;
                    // Full reconciliation already proved every existing key.
                    // Only a never-created condition on a related lot is 0/v0.
                    $qty = $balance['qty'] ?? '0.000';
                    $total = $total->plus($qty);
                    $lots[] = ['id' => $lot['id'], 'lot_code' => $lot['lot_code'], 'origin_received_at' => $lot['origin_received_at'],
                        'fifo_at' => $lot['fifo_at'], 'qty_before' => $qty, 'balance_version' => $balance['version'] ?? 0, 'balance_exists' => $balance !== null];
                }
                $site = $this->site($db, $siteId, $scope['states'][$siteId]['block_code']);
                // HMAC is scoped to the actor and exact source facts; the clock
                // is presentation only. No financial/catalog-private data enters
                // the public payload or a guessable unsalted fingerprint.
                $fingerprint = hash_hmac('sha256', json_encode(['actor' => $actor->id, 'scope' => $scope, 'product_id' => $productId,
                    'condition' => $condition, 'site' => $site, 'facts' => $facts], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (string) config('app.key'));

                return ['as_of' => $this->asOf(), 'site' => $site, 'product' => $this->option($product), 'condition' => $condition,
                    ...$scope['states'][$siteId], 'total_qty_before' => (string) $total->toScale(3), 'lots' => $lots, 'source_fingerprint' => $fingerprint];
            });
        } catch (DomainError $error) {
            $this->access->assertCurrent($actor, $scope);
            throw new DomainError($error->errorCode === 'INVENTORY_STOCK_SOURCE_LIMIT' ? 'STOCK_ADJUSTMENT_SOURCE_LIMIT' : 'STOCK_ADJUSTMENT_SOURCE_INCONSISTENT',
                $error->errorCode === 'INVENTORY_STOCK_SOURCE_LIMIT' ? 'Nguồn tồn kho vượt giới hạn đối chiếu 20.000 bản ghi; chưa thể cung cấp đủ lô để điều chỉnh.'
                    : 'Số dư tồn kho chưa khớp sổ kho. Cần đối chiếu nguồn trước khi điều chỉnh.', $error->errorCode === 'INVENTORY_STOCK_SOURCE_LIMIT' ? 422 : 409);
        }
        $this->access->assertCurrent($actor, $scope);

        return $result;
    }

    private function relatedProducts(Connection $db, string $siteId): Builder
    {
        return $db->table('products')->whereExists(fn (Builder $q): Builder => $q->selectRaw('1')->from('lots')
            ->whereColumn('lots.product_id', 'products.id')->where(fn (Builder $related): Builder => $this->relatedLot($related, $siteId, 'lots.id')));
    }

    private function relatedLot(Builder $query, string $siteId, string $lotColumn): Builder
    {
        return $query->whereExists(static fn (Builder $q): Builder => $q->selectRaw('1')->from('stock_balances as b')
            ->join('stock_locations as l', 'l.id', '=', 'b.location_id')->where('l.type', 'SITE')->where('l.site_id', $siteId)->whereColumn('b.lot_id', $lotColumn))
            ->orWhereExists(static fn (Builder $q): Builder => $q->selectRaw('1')->from('stock_movements as m')
                ->where('m.location_type', 'SITE')->where('m.site_id', $siteId)->whereColumn('m.lot_id', $lotColumn));
    }

    /** @return array{id:string,code:string,name:string,label:string} */
    private function site(Connection $db, string $siteId, ?string $blockCode): array
    {
        $row = $db->table('sites')->where('id', $siteId)->where('is_active', true)->first(['id', 'code', 'name']);
        abort_if($row === null, 403);

        return [...$this->option($row), 'label' => $this->siteLabel($row, $blockCode)];
    }

    /** @return array{id:string,code:string,name:string,label:string} */
    private function option(stdClass $row): array
    {
        return ['id' => (string) $row->id, 'code' => (string) $row->code, 'name' => (string) $row->name, 'label' => (string) $row->name];
    }

    private function siteLabel(stdClass $row, ?string $blockCode): string
    {
        return $row->name.match ($blockCode) {
            'COUNTING' => ' (Đang kiểm kê · Khóa)', 'NOT_READY' => ' (Chưa sẵn sàng · Khóa)', default => ' (Sẵn sàng)',
        };
    }

    private function asOf(): string
    {
        return $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
    }

    private function bounded(Connection $db, Builder $query): void
    {
        if ($db->query()->fromSub($query->selectRaw('1 as adjustment_row')->limit(self::LIMIT + 1), 'adjustment_row_limit')->count() > self::LIMIT) {
            throw new DomainError('STOCK_ADJUSTMENT_SOURCE_LIMIT', 'Danh sách lựa chọn vượt giới hạn 20.000 bản ghi.', 422);
        }
    }
}
