<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Catalog\CatalogKind;
use App\Modules\Catalog\CatalogRecord;
use App\Modules\Catalog\CatalogResource;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Support\Clock\Clock;
use App\Support\Errors\DomainError;
use DateTimeZone;
use Illuminate\Database\Connection;

/** Only native Reason metadata; one report snapshot and an exact fresh primary scope guard. */
final readonly class ReasonCatalogReadModel
{
    private const int LIMIT = 20000;

    public function __construct(private ReasonCatalogAccess $access, private ReadSnapshot $snapshots, private Clock $clock) {}

    /** @param array{page:int,reason_id:?string} $filters
     * @return array<string,mixed>
     */
    public function read(User $actor, array $filters): array
    {
        $scope = $this->access->scope($actor);
        try {
            return $this->snapshots->run(function (Connection $db) use ($scope, $filters): array {
                $asOf = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
                $source = $db->table('reasons')->select('id')->limit(self::LIMIT + 1);
                $total = $db->query()->fromSub($source, 'bounded_reasons')->count();
                if ($total > self::LIMIT) {
                    throw new DomainError('REASON_CATALOG_SOURCE_LIMIT', 'Danh mục vượt giới hạn 20.000 lý do; chưa thể cung cấp dữ liệu đầy đủ.', 422);
                }
                // Binary comparison also rejects lowercase/collation-equal corrupt values outside the page.
                if ($db->table('reasons')->whereRaw('BINARY `type` NOT IN (?, ?)', ['WASTE', 'ADJUSTMENT'])->orWhereNull('type')->exists()) {
                    throw $this->unsupportedType();
                }
                $last = max(1, intdiv($total, 2) + ($total % 2 === 0 ? 0 : 1));
                $page = min($filters['page'], $last);
                $model = CatalogKind::Reasons->model();
                $reasons = [];
                foreach ($model::on($db->getName())->orderBy('code')->orderBy('id')->offset(($page - 1) * 2)->limit(2)->get() as $reason) {
                    $reasons[] = $this->reason($reason);
                }
                $selected = $filters['reason_id'] === null ? null : $model::on($db->getName())->findOrFail($filters['reason_id']);

                return ['as_of' => $asOf, 'filters' => ['page' => $page, 'reason_id' => $filters['reason_id']],
                    'capabilities' => ['manage' => $scope['manage']],
                    'scope' => [...$scope, 'label' => $scope['manage'] ? 'Quyền quản lý danh mục lý do dùng chung.'
                        : 'Danh mục lý do dùng chung; quyền xem tại '.count($scope['catalog_site_ids']).' sạp được phân công.'],
                    'reasons' => $reasons, 'selected_reason' => $selected === null ? null : $this->reason($selected),
                    'pagination' => ['page' => $page, 'last_page' => $last, 'total' => $total, 'per_page' => 2]];
            });
        } finally {
            $this->access->assertCurrent($actor, $scope);
        }
    }

    /** @return array<string,mixed> */
    private function reason(CatalogRecord $reason): array
    {
        if (! in_array($reason->getAttribute('type'), ['WASTE', 'ADJUSTMENT'], true)) {
            throw $this->unsupportedType();
        }

        return CatalogResource::entry(CatalogKind::Reasons, $reason);
    }

    private function unsupportedType(): DomainError
    {
        return new DomainError('REASON_CATALOG_SOURCE_INCONSISTENT', 'Danh mục có loại lý do chưa được hỗ trợ. Vui lòng tải lại hoặc kiểm tra dữ liệu nguồn.', 409);
    }
}
