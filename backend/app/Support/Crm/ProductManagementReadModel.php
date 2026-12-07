<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\Product;
use App\Models\User;
use App\Modules\Catalog\CatalogKind;
use App\Modules\Catalog\CatalogResource;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Support\Clock\Clock;
use App\Support\Errors\DomainError;
use DateTimeZone;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;

/** Metadata only: no stock, price, quantity, supplier or financial projection. */
final readonly class ProductManagementReadModel
{
    private const int LIMIT = 20000;

    public function __construct(private ProductManagementAccess $access, private ReadSnapshot $snapshots,
        private Clock $clock, private ProductManagementUrls $urls) {}

    /** @param array{search:string,category:?string,page:int,product_id:?string} $filters
     * @return array<string,mixed>
     */
    public function read(User $actor, array $filters): array
    {
        $scope = $this->access->scope($actor);
        try {
            $asOf = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');

            return $this->snapshots->run(function (Connection $db) use ($scope, $filters, $asOf): array {
                $this->boundProducts($db);
                $query = Product::on($db->getName());
                if ($filters['category'] !== null) {
                    $query->where('category', $filters['category']);
                }
                if ($filters['search'] !== '') {
                    $needle = $this->needle($filters['search']);
                    $query->where(static function (Builder $query) use ($needle): void {
                        $query->whereRaw("CONVERT(code USING utf8mb4) LIKE ? ESCAPE '!'", [$needle])
                            ->orWhereRaw("CONVERT(name USING utf8mb4) LIKE ? ESCAPE '!'", [$needle]);
                    });
                }
                $total = (clone $query)->count();
                $pagination = $this->pagination($total, $filters['page'], 2);
                $products = [];
                foreach ($query->orderBy('code')->orderBy('id')->offset(($pagination['page'] - 1) * 2)->limit(2)->get() as $product) {
                    $products[] = $this->product($product);
                }
                $selected = $filters['product_id'] === null ? null : Product::on($db->getName())->findOrFail($filters['product_id']);

                return ['as_of' => $asOf, 'filters' => [...$filters, 'page' => $pagination['page']],
                    'capabilities' => ['manage' => $scope['manage']],
                    'scope' => [...$scope, 'label' => $scope['manage'] ? 'Quyền quản lý danh mục sản phẩm dùng chung.'
                        : 'Danh mục sản phẩm dùng chung; quyền xem tại '.count($scope['catalog_site_ids']).' sạp được phân công.'],
                    'products' => $products, 'selected_product' => $selected === null ? null : $this->product($selected),
                    'pagination' => $pagination];
            });
        } finally {
            $this->access->assertCurrent($actor, $scope);
        }
    }

    /** Bounded searchable distinct native category strings; fixed20, never invented category IDs.
     * @param  array{search:string,page:int}  $filters
     * @return array<string,mixed>
     */
    public function categories(User $actor, array $filters): array
    {
        $scope = $this->access->scope($actor);
        try {
            $asOf = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');

            return $this->snapshots->run(function (Connection $db) use ($filters, $asOf): array {
                $this->boundProducts($db);
                $query = $db->table('products')->whereNotNull('category')->select('category')->distinct();
                if ($filters['search'] !== '') {
                    $query->whereRaw("CONVERT(category USING utf8mb4) LIKE ? ESCAPE '!'", [$this->needle($filters['search'])]);
                }
                $total = $db->query()->fromSub(clone $query, 'product_categories')->count();
                $pagination = $this->pagination($total, $filters['page'], 20);
                $rows = [];
                foreach ($query->orderBy('category')->offset(($pagination['page'] - 1) * 20)->limit(20)->get() as $row) {
                    $rows[] = ['value' => $row->category, 'label' => $row->category];
                }

                return ['as_of' => $asOf, 'search' => $filters['search'], 'rows' => $rows, 'pagination' => $pagination];
            });
        } finally {
            $this->access->assertCurrent($actor, $scope);
        }
    }

    /** @return array<string,mixed> */
    private function product(Product $product): array
    {
        $entry = CatalogResource::entry(CatalogKind::Products, $product);
        $entry['image_url'] = $this->urls->office($entry['image_url']);

        return $entry;
    }

    private function boundProducts(Connection $db): void
    {
        $source = $db->table('products')->select('id')->limit(self::LIMIT + 1);
        if ($db->query()->fromSub($source, 'bounded_products')->count() > self::LIMIT) {
            throw new DomainError('PRODUCT_MANAGEMENT_SOURCE_LIMIT', 'Danh mục vượt giới hạn 20.000 sản phẩm; chưa thể cung cấp dữ liệu đầy đủ.', 422);
        }
    }

    private function needle(string $value): string
    {
        return '%'.strtr($value, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
    }

    /** @return array{page:int,last_page:int,total:int,per_page:int} */
    private function pagination(int $total, int $requested, int $perPage): array
    {
        $last = max(1, intdiv($total, $perPage) + ($total % $perPage === 0 ? 0 : 1));

        return ['page' => min($requested, $last), 'last_page' => $last, 'total' => $total, 'per_page' => $perPage];
    }
}
