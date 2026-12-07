<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Support\Clock\Clock;
use App\Support\Errors\DomainError;
use DateTimeZone;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use stdClass;

/** Bounded, task-specific active choices for the native create-only plan form. */
final readonly class PurchasePlanCreateReadModel
{
    public const int OPTIONS_LIMIT = 20000;

    public function __construct(private PurchasePlanCreateAccess $access, private ReadSnapshot $snapshot, private Clock $clock) {}

    /** @return array<string,mixed> */
    public function page(User $actor, ?string $siteId = null): array
    {
        $scope = $this->access->scope($actor, $siteId);
        $result = $this->snapshot->run(function (Connection $db) use ($scope, $siteId): array {
            $query = $db->table('sites')->whereIn('id', $scope['site_ids'])->where('is_active', true);
            $this->bounded($db, clone $query);
            $sites = $query->orderBy('code')->orderBy('id')->get(['id', 'code', 'name'])
                ->map(static fn (stdClass $row): array => ['id' => (string) $row->id, 'code' => (string) $row->code,
                    'name' => (string) $row->name, 'label' => $row->code.' · '.$row->name])->values()->all();
            if ($sites === []) {
                abort(403, 'Không còn sạp đang hoạt động để lập kế hoạch.');
            }

            return ['sites' => $sites, 'initialSiteId' => $siteId ?? $sites[0]['id'],
                'initialDate' => $this->clock->now()->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))->format('Y-m-d')];
        });
        $this->access->assertCurrent($actor, $scope);

        return [...$result, ...$this->access->pagePermissions($actor)];
    }

    /** @return array<string,mixed> */
    public function options(User $actor, string $siteId): array
    {
        $scope = $this->access->scope($actor, $siteId);
        $result = $this->snapshot->run(function (Connection $db) use ($siteId, $scope): array {
            $site = $db->table('sites')->where('id', $siteId)->where('is_active', true)->first(['id', 'code', 'name']);
            abort_if($site === null, 403);
            $suppliers = $db->table('suppliers')->where('is_active', true);
            $products = $db->table('products')->where('is_active', true);
            $this->bounded($db, clone $suppliers);
            $this->bounded($db, clone $products);
            $project = static fn (stdClass $row): array => ['id' => (string) $row->id, 'code' => (string) $row->code, 'name' => (string) $row->name];

            return ['as_of' => $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z'),
                'site' => $project($site),
                'suppliers' => $suppliers->orderBy('code')->orderBy('id')->get(['id', 'code', 'name'])->map($project)->values()->all(),
                'products' => $products->orderBy('code')->orderBy('id')->get(['id', 'code', 'name'])->map($project)->values()->all(),
                'can_manage_cost' => in_array($siteId, $scope['cost_site_ids'], true),
                'limits' => ['lines' => 200, 'qty_scale' => 3, 'cost_scale' => 4, 'options' => self::OPTIONS_LIMIT]];
        });
        $this->access->assertCurrent($actor, $scope);

        return $result;
    }

    private function bounded(Connection $db, Builder $query): void
    {
        if ($db->query()->fromSub($query->selectRaw('1 as plan_create_option')->limit(self::OPTIONS_LIMIT + 1), 'plan_create_option_limit')->count() > self::OPTIONS_LIMIT) {
            throw new DomainError('PLAN_CREATE_OPTIONS_LIMIT', 'Danh sách lựa chọn vượt giới hạn 20.000 bản ghi; chưa thể cung cấp đầy đủ biểu mẫu.', 422);
        }
    }
}
