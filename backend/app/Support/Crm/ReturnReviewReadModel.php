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

/** All figures share one snapshot; original debt and present refund cash are never conflated. */
final readonly class ReturnReviewReadModel
{
    public function __construct(private ReturnReviewAccess $access, private ReturnReviewSourceProof $source,
        private ReadSnapshot $snapshots, private Clock $clock) {}

    /**
     * @param  array{site_id:?string,group:string,page:int,selected_id:?string}  $filters
     * @return array<string,mixed>
     */
    public function read(User $actor, array $filters, bool $forExport = false): array
    {
        $scope = $this->access->scope($actor, $filters['site_id']);
        $asOf = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
        try {
            $captured = $this->snapshots->run(function (Connection $db) use ($actor, $scope, $filters, $asOf): array {
                $facts = $this->source->capture($db, $actor, $scope, $asOf);
                $site = $filters['site_id'] === null ? null : $db->table('sites')->where('id', $filters['site_id'])->first(['id', 'name']);

                return ['facts' => $facts, 'selected_site' => $site === null ? null : ['id' => (string) $site->id, 'label' => (string) $site->name]];
            });
        } catch (DomainError $error) {
            $this->access->assertCurrent($actor, $scope);
            throw $error;
        }
        $this->access->assertCurrent($actor, $scope);
        $all = $captured['facts']['cases'];
        $tabs = ['all' => count($all), 'legacy' => 0, 'void' => 0];
        $matched = [];
        $voidQueue = null;
        foreach ($all as $case) {
            $tabs['legacy'] += $case['_legacy'] ? 1 : 0;
            $tabs['void'] += $case['_void'] ? 1 : 0;
            $public = array_diff_key($case, ['_legacy' => true, '_void' => true]);
            if ($case['_void'] && $voidQueue === null) {
                $voidQueue = $public;
            }
            if ($filters['group'] === 'all' || ($filters['group'] === 'legacy' && $case['_legacy']) || ($filters['group'] === 'void' && $case['_void'])) {
                $matched[] = $public;
            }
        }
        $total = count($matched);
        $last = max(1, (int) ceil($total / 3));
        $page = min($filters['page'], $last);
        $selectedIndex = null;
        if ($filters['selected_id'] !== null) {
            foreach ($matched as $index => $case) {
                if ($case['id'] === $filters['selected_id']) {
                    $selectedIndex = $index;
                    break;
                }
            }
            abort_if($selectedIndex === null, 404);
            $page = intdiv($selectedIndex, 3) + 1;
        }
        $rows = array_slice($matched, ($page - 1) * 3, 3);
        $detail = $selectedIndex === null ? ($rows[0] ?? null) : $matched[$selectedIndex];
        $fingerprint = hash_hmac('sha256', json_encode(['actor' => $actor->id, 'scope' => $scope,
            'filters' => ['site_id' => $filters['site_id'], 'group' => $filters['group']], 'facts' => $captured['facts'],
            'selected_site' => $captured['selected_site']], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (string) config('app.key'));
        $result = ['basis' => 'RETURN_CASE_HISTORY', 'as_of' => $asOf, 'filters' => [...$filters, 'page' => $page, 'selected_id' => $detail['id'] ?? null],
            'scope' => ['site_ids' => $scope['site_ids'], 'selected_site' => $captured['selected_site'],
                'label' => $captured['selected_site'] === null ? 'Tất cả sạp được phân quyền' : $captured['selected_site']['label']],
            'tabs' => $tabs, 'records' => ['rows' => $rows, 'pagination' => ['page' => $page, 'last_page' => $last, 'total' => $total, 'per_page' => 3]],
            'detail' => $detail, 'void_queue' => $voidQueue, 'source_fingerprint' => $fingerprint, 'cash_review_url' => null,
            'semantics' => 'Số hồ sơ cũ/hủy cần đối soát chỉ tính trường hợp đã được phép phân loại; dữ liệu tài chính bị ẩn không được coi là 0 hoặc suy ra chính sách.'];
        if ($forExport) {
            $result['_export_cases'] = $matched;
            $result['_access_scope'] = $scope;
        }

        return $result;
    }

    /**
     * @param  array{search:string,page:int,per_page:int}  $filters
     * @return array<string,mixed>
     */
    public function lookup(User $actor, array $filters): array
    {
        $scope = $this->access->scope($actor);
        $result = $this->snapshots->run(function (Connection $db) use ($scope, $filters): array {
            $query = $db->table('sites')->whereIn('id', $scope['all_site_ids']);
            if ($filters['search'] !== '') {
                $needle = '%'.strtr($filters['search'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                $query->where(static fn (Builder $q): Builder => $q->whereRaw("CONVERT(code USING utf8mb4) LIKE ? ESCAPE '!'", [$needle])->orWhereRaw("name LIKE ? ESCAPE '!'", [$needle]));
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
}
