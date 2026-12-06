<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeZone;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use stdClass;

/** ST-005 shared catalog and lifetime, permission-scoped product activity. */
final readonly class ProductCatalogReadModel
{
    public const string BASIS = 'SOLD_AFTER_VOID_BEFORE_RETURNS';

    public function __construct(private ProductCatalogAccess $access, private ReadSnapshot $snapshot,
        private ProductCatalogSourceProof $proof, private CanonicalPayload $canonical, private Clock $clock) {}

    /** @param array{search:string,active:string,page:int} $filters
     * @return array<string,mixed>
     */
    public function read(User $actor, array $filters, bool $forExport = false): array
    {
        $scope = $this->access->scope($actor);
        $asOf = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
        $result = $this->snapshot->run(function (Connection $db) use ($filters, $scope, $asOf, $forExport): array {
            $columns = ['id', 'code', 'name', 'category', 'unit', 'is_active', 'version', 'image_attachment_id', 'updated_at'];
            // These bounded metadata rows form the fingerprint and global active count;
            // only the requested four table rows leave the normal JSON projection.
            $metadata = $db->table('products')->orderBy('id')->limit(ProductCatalogSourceProof::LIMIT + 1)->get($columns);
            if ($metadata->count() > ProductCatalogSourceProof::LIMIT) {
                throw new DomainError('PRODUCT_CATALOG_LIMIT', 'Danh mục vượt giới hạn 20.000 sản phẩm; chưa thể cung cấp ảnh chụp đầy đủ.', 422);
            }
            $activity = $this->proof->capture($db, $scope['site_ids'], $scope['metrics'], $asOf);
            $query = $this->products($db, $filters);
            $page = (clone $query)->paginate(4, $columns, 'page', $filters['page']);
            $project = fn (stdClass $product): array => $this->product($product, $scope, $activity['metrics']);
            $rows = array_map($project, $page->items());
            $summary = [];
            foreach (['received', 'sold', 'waste'] as $metric) {
                $known = $scope['metrics'][$metric] && $activity['metrics'][$metric]['available'];
                $summary[$metric] = ['available' => $known, 'qty' => $known ? $activity['metrics'][$metric]['qty'] : null];
            }
            $rate = $summary['waste']['available'] && $summary['received']['available'] && BigDecimal::of($summary['received']['qty'])->isPositive()
                ? BigDecimal::of($summary['waste']['qty'])->multipliedBy(100)->dividedBy($summary['received']['qty'], 2, RoundingMode::HALF_UP)->__toString() : null;
            $summary['active_products'] = ['available' => true, 'count' => $metadata->filter(static fn (stdClass $product): bool => (bool) $product->is_active)->count(),
                'caption' => 'Áp dụng trên toàn bộ sạp'];
            $summary['received']['caption'] = $this->caption('received', $scope['metrics']['received'], $summary['received']['available']);
            $summary['sold']['caption'] = $this->caption('sold', $scope['metrics']['sold'], $summary['sold']['available']);
            $summary['waste']['rate_pct'] = $rate;
            $summary['waste']['caption'] = $rate === null
                ? (! $summary['waste']['available'] ? $this->caption('waste', $scope['metrics']['waste'], false)
                    : (! $summary['received']['available'] ? 'Chưa đủ số liệu nhận NCC để tính tỷ lệ' : 'Chưa có lượng nhận NCC để tính tỷ lệ'))
                : 'Tỷ lệ hao hụt: '.str_replace('.', ',', $rate).'%';
            $semantics = [
                'received' => 'Lũy kế kg thực nhận từ phiếu nhận NCC đã ghi sổ trong các sạp được phân quyền; không gồm tồn đầu, khách trả, điều chỉnh hoặc điều chuyển.',
                'sold' => 'Xuất FIFO gốc trừ lượng đảo đơn đã ghi sổ; chưa trừ hàng khách trả. Sửa giá không đổi số kg đã bán.',
                'waste' => 'Hao hụt tại sạp đã ghi sổ, gồm hao hụt khi chốt kiểm kê và hàng khách trả bị hủy; không gồm hao hụt đang chuyển hoặc điều chỉnh tồn.',
                'rate' => 'Hao hụt chia lượng nhận NCC, nhân 100, làm tròn hai số lẻ. Không tính khi lượng nhận bằng 0; tỷ lệ có thể lớn hơn 100%.',
            ];
            $public = ['as_of' => $asOf, 'captured_at' => $asOf, 'basis' => self::BASIS, 'filters' => $filters,
                'capabilities' => ['manage' => $scope['manage']],
                'scope' => ['site_ids' => $scope['site_ids'], 'label' => $scope['site_ids'] === []
                    ? 'Danh mục dùng chung · Chưa có sạp được phân quyền để tổng hợp số liệu'
                    : 'Lũy kế trong '.count($scope['site_ids']).' sạp được phân quyền; không đại diện sạp ngoài phạm vi', 'metrics' => $scope['metrics']],
                'summary' => $summary, 'products' => ['rows' => $rows,
                    'pagination' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'per_page' => 4]],
                'semantics' => $semantics];
            // HMAC prevents guessing hidden provenance from a plain public hash.
            // Page and wall-clock capture text deliberately do not make exports stale.
            $public['source_fingerprint'] = hash_hmac('sha256', $this->canonical->hash([
                'products' => $metadata->map(static fn (stdClass $product): array => (array) $product)->all(),
                'activity' => $activity['fingerprint'], 'scope' => $scope, 'basis' => self::BASIS,
                'filters' => ['search' => $filters['search'], 'active' => $filters['active']], 'summary' => $summary, 'semantics' => $semantics,
            ]), (string) config('app.key'));
            if ($forExport) {
                $public['_export_rows'] = (clone $query)->limit(ProductCatalogSourceProof::LIMIT)->get($columns)->map($project)->all();
                $public['_access_scope'] = $scope;
            }

            return $public;
        });
        $this->access->assertCurrent($actor, $scope);

        return $result;
    }

    /** @param array{search:string,active:string,page:int} $filters */
    private function products(Connection $db, array $filters): Builder
    {
        $query = $db->table('products')->when($filters['active'] !== 'all', static fn (Builder $q): Builder => $q->where('is_active', $filters['active'] === '1'));
        if ($filters['search'] !== '') {
            $search = '%'.str_replace(['=', '%', '_'], ['==', '=%', '=_'], $filters['search']).'%';
            $query->where(static fn (Builder $q): Builder => $q->whereRaw("CONVERT(code USING utf8mb4) LIKE ? ESCAPE '='", [$search])->orWhereRaw("name LIKE ? ESCAPE '='", [$search]));
        }

        return $query->orderBy('code')->orderBy('id');
    }

    /** @param array{manage:bool,site_ids:list<string>,catalog_site_ids:list<string>,metrics:array{received:bool,sold:bool,waste:bool}} $scope
     * @param  array<string,array<string,mixed>>  $metrics
     * @return array<string,mixed>
     */
    private function product(stdClass $product, array $scope, array $metrics): array
    {
        $availability = [];
        $quantities = [];
        foreach (['received', 'sold', 'waste'] as $metric) {
            $availability[$metric] = $scope['metrics'][$metric] && ! $metrics[$metric]['invalid_all'] && ! isset($metrics[$metric]['invalid_products'][$product->id]);
            $quantities[$metric.'_qty'] = $availability[$metric] ? ($metrics[$metric]['products'][$product->id] ?? '0.000') : null;
        }

        return ['id' => $product->id, 'code' => $product->code, 'name' => $product->name, 'category' => $product->category,
            'unit' => $product->unit, 'is_active' => (bool) $product->is_active, 'version' => (int) $product->version,
            'image_url' => $product->image_attachment_id === null ? null : '/api/office/v1/attachments/'.$product->image_attachment_id,
            ...$quantities, 'availability' => $availability, 'permissions' => ['edit' => $scope['manage']]];
    }

    private function caption(string $metric, bool $permission, bool $proven): string
    {
        $label = match ($metric) {
            'received' => 'lượng nhận NCC', 'sold' => 'lượng đã bán', default => 'hao hụt'
        };
        if (! $permission) {
            return 'Chưa đủ quyền xem '.$label.' trong sạp được phân quyền';
        }
        if (! $proven) {
            return 'Chưa đủ bằng chứng cho '.$label;
        }

        return match ($metric) {
            'received' => 'Lũy kế nhận hàng từ NCC', 'sold' => 'Xuất bán FIFO tại các sạp', default => 'Hao hụt đã ghi sổ tại sạp'
        };
    }
}
