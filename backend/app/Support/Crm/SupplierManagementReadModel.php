<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\Supplier;
use App\Models\User;
use App\Modules\Catalog\CatalogKind;
use App\Modules\Catalog\CatalogResource;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Support\Clock\Clock;
use DateTimeZone;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;

/** Only supplier metadata: no supplier payable, payment, stock or financial projections. */
final readonly class SupplierManagementReadModel
{
    public function __construct(private SupplierManagementAccess $access, private ReadSnapshot $snapshots, private Clock $clock) {}

    /** @param array{search:string,active:string,page:int,supplier_id:?string} $filters
     * @return array<string,mixed>
     */
    public function read(User $actor, array $filters): array
    {
        $scope = $this->access->scope($actor);
        try {
            $asOf = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');

            return $this->snapshots->run(static function (Connection $db) use ($scope, $filters, $asOf): array {
                $query = Supplier::on($db->getName());
                if ($filters['active'] !== 'all') {
                    $query->where('is_active', $filters['active'] === '1');
                }
                if ($filters['search'] !== '') {
                    $needle = '%'.strtr($filters['search'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                    $query->where(static function (Builder $q) use ($needle): void {
                        $q->whereRaw("CONVERT(`code` USING utf8mb4) LIKE ? ESCAPE '!'", [$needle])
                            ->orWhereRaw("CONVERT(`name` USING utf8mb4) LIKE ? ESCAPE '!'", [$needle])
                            ->orWhereRaw("CONVERT(`contact` USING utf8mb4) LIKE ? ESCAPE '!'", [$needle])
                            ->orWhereRaw("CONVERT(`phone` USING utf8mb4) LIKE ? ESCAPE '!'", [$needle]);
                    });
                }
                $total = (clone $query)->count();
                $last = max(1, (int) ceil($total / 20));
                $page = min($filters['page'], $last);
                $rows = [];
                foreach ($query->orderBy('code')->orderBy('id')->offset(($page - 1) * 20)->limit(20)->get() as $supplier) {
                    $rows[] = CatalogResource::entry(CatalogKind::Suppliers, $supplier);
                }
                $selected = null;
                if ($filters['supplier_id'] !== null) {
                    $record = Supplier::on($db->getName())->find($filters['supplier_id']);
                    abort_if($record === null, 404);
                    $selected = CatalogResource::entry(CatalogKind::Suppliers, $record);
                }

                return ['as_of' => $asOf, 'filters' => [...$filters, 'page' => $page], 'capabilities' => ['manage' => $scope['manage']],
                    'records' => ['rows' => $rows, 'pagination' => ['page' => $page, 'last_page' => $last, 'total' => $total, 'per_page' => 20]], 'selected' => $selected];
            });
        } finally {
            $this->access->assertCurrent($actor, $scope);
        }
    }
}
