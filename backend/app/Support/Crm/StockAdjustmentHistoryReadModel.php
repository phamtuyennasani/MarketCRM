<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\AdminStockAdjustment;
use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Support\Clock\Clock;
use App\Support\Errors\DomainError;
use DateTimeZone;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use stdClass;

/** Document-grain history and complete original allocation lines from one report snapshot. */
final readonly class StockAdjustmentHistoryReadModel
{
    public function __construct(private StockAdjustmentHistoryAccess $access, private StockAdjustmentHistorySource $source,
        private ReadSnapshot $snapshots, private Clock $clock) {}

    /** @param array{site_id:?string,kind:string,page:int,selected_id:?string} $filters
     * @return array<string,mixed>
     */
    public function read(User $actor, array $filters, bool $forExport = false): array
    {
        $scope = $this->access->scope($actor, $filters['site_id']);
        $capturedAt = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
        try {
            $captured = $this->snapshots->run(function (Connection $db) use ($scope, $filters): array {
                $facts = $this->source->capture($db, $scope['site_ids'], $filters['kind']);
                $selectedSite = $filters['site_id'] === null ? null : $db->table('sites')->where('id', $filters['site_id'])->first(['id', 'name']);

                return ['facts' => $facts, 'selected_site' => $selectedSite === null ? null : ['id' => (string) $selectedSite->id, 'label' => (string) $selectedSite->name]];
            });
        } catch (DomainError $error) {
            $this->access->assertCurrent($actor, $scope);
            throw $error;
        }
        $this->access->assertCurrent($actor, $scope);
        $documents = $captured['facts']['documents'];
        $total = count($documents);
        $last = max(1, (int) ceil($total / 2));
        $page = min($filters['page'], $last);
        $selectedIndex = null;
        if ($filters['selected_id'] !== null) {
            foreach ($documents as $index => $document) {
                if ($document['id'] === $filters['selected_id']) {
                    $selectedIndex = $index;
                    break;
                }
            }
            abort_if($selectedIndex === null, 404);
            $page = intdiv($selectedIndex, 2) + 1;
        }
        $rows = array_slice($documents, ($page - 1) * 2, 2);
        $detail = $selectedIndex === null ? ($rows[0] ?? null) : $documents[$selectedIndex];
        $fingerprint = hash_hmac('sha256', json_encode(['actor' => $actor->id, 'scope' => $scope,
            'filters' => ['site_id' => $filters['site_id'], 'kind' => $filters['kind']], 'facts' => $captured['facts'],
            'selected_site' => $captured['selected_site']], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (string) config('app.key'));
        $result = ['as_of' => $capturedAt, 'filters' => [...$filters, 'page' => $page, 'selected_id' => $detail['id'] ?? null],
            'scope' => ['site_ids' => $scope['site_ids'], 'selected_site' => $captured['selected_site'],
                'label' => $captured['selected_site'] === null ? 'Tất cả sạp được phân quyền' : $captured['selected_site']['label']],
            'records' => ['rows' => $rows, 'pagination' => ['page' => $page, 'last_page' => $last, 'total' => $total, 'per_page' => 2]],
            'detail' => $detail, 'source_fingerprint' => $fingerprint];
        if ($forExport) {
            $result['_export_documents'] = $documents;
            $result['_access_scope'] = $scope;
        }

        return $result;
    }

    /** Read a public original document, independent of list filters or current writer eligibility.
     * @return array<string,mixed>
     */
    public function detail(User $actor, string $id): array
    {
        $observed = AdminStockAdjustment::query()->select(['id', 'site_id'])->findOrFail($id);
        $scope = $this->access->scope($actor, $observed->site_id);
        try {
            $facts = $this->snapshots->run(fn (Connection $db): array => $this->source->capture($db, $scope['site_ids'], 'all', $id));
        } catch (DomainError $error) {
            $this->access->assertCurrent($actor, $scope);
            throw $error;
        }
        $this->access->assertCurrent($actor, $scope);
        abort_if($facts['documents'] === [], 404);

        return $facts['documents'][0];
    }

    /** @param array{search:string,page:int,per_page:int} $filters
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
