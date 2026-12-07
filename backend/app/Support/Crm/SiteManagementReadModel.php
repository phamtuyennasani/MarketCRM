<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Support\Clock\Clock;
use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use stdClass;
use Throwable;

/** Global site metadata with separately authorized opening-draft references. */
final readonly class SiteManagementReadModel
{
    private const int LIMIT = 20000;

    public function __construct(private SiteManagementAccess $access, private ReadSnapshot $snapshots, private Clock $clock) {}

    /**
     * @param  array{search:string,active:string,page:int,selected_id:?string,mode:string}  $filters
     * @return array<string,mixed>
     */
    public function read(User $actor, array $filters): array
    {
        $scope = $this->access->scope($actor);
        $asOf = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
        try {
            $records = $this->snapshots->run(function (Connection $db) use ($scope, $filters): array {
                $query = $db->table('sites');
                if ($filters['active'] !== 'all') {
                    $query->where('is_active', $filters['active'] === '1');
                }
                if ($filters['search'] !== '') {
                    $needle = '%'.strtr($filters['search'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                    $query->where(static fn (Builder $q): Builder => $q->whereRaw("CONVERT(code USING utf8mb4) LIKE ? ESCAPE '!'", [$needle])
                        ->orWhereRaw("name LIKE ? ESCAPE '!'", [$needle]));
                }
                $this->bound($db, clone $query);
                $sites = $query->orderBy('code')->orderBy('id')->get(['id', 'code', 'name', 'location_note', 'is_active', 'opening_status', 'ready_at', 'version']);
                $openingGrants = array_fill_keys($scope['opening_site_ids'], true);
                $readable = [];
                foreach ($sites as $site) {
                    if (isset($openingGrants[$site->id])) {
                        $readable[] = (string) $site->id;
                    }
                }
                $drafts = [];
                if ($readable !== []) {
                    $query = $db->table('opening_balances')->whereIn('site_id', $readable)->where('status', 'DRAFT');
                    $this->bound($db, clone $query);
                    // Native opening listing order, not a claim that each site
                    // can have only one draft or that an ID is an opening date.
                    foreach ($query->orderByDesc('opening_at')->orderBy('id')->get(['id', 'site_id', 'code']) as $draft) {
                        $drafts[$draft->site_id] ??= ['id' => (string) $draft->id, 'code' => (string) $draft->code];
                    }
                }
                $rows = [];
                foreach ($sites as $site) {
                    $rows[] = $this->site($site, isset($openingGrants[$site->id]), $drafts[$site->id] ?? null);
                }

                return $rows;
            });
        } catch (Throwable $error) {
            $this->access->assertCurrent($actor, $scope);
            throw $error;
        }
        $this->access->assertCurrent($actor, $scope);
        $total = count($records);
        $last = max(1, (int) ceil($total / 3));
        $page = min($filters['page'], $last);
        $selectedIndex = null;
        if ($filters['mode'] === 'edit' && $filters['selected_id'] !== null) {
            foreach ($records as $index => $site) {
                if ($site['id'] === $filters['selected_id']) {
                    $selectedIndex = $index;
                    break;
                }
            }
            abort_if($selectedIndex === null, 404);
            $page = intdiv($selectedIndex, 3) + 1;
        }
        $rows = array_slice($records, ($page - 1) * 3, 3);
        $selected = $filters['mode'] === 'create' ? null : ($selectedIndex === null ? ($rows[0] ?? null) : $records[$selectedIndex]);

        return ['as_of' => $asOf, 'filters' => [...$filters, 'page' => $page, 'selected_id' => $selected['id'] ?? null],
            'records' => ['rows' => $rows, 'pagination' => ['page' => $page, 'last_page' => $last, 'total' => $total, 'per_page' => 3]],
            'selected' => $selected];
    }

    /**
     * @param  array{id:string,code:string}|null  $draft
     * @return array<string,mixed>
     */
    private function site(stdClass $site, bool $opening, ?array $draft): array
    {
        return ['id' => (string) $site->id, 'code' => (string) $site->code, 'name' => (string) $site->name,
            'location_note' => $site->location_note, 'is_active' => (bool) $site->is_active,
            'opening_status' => (string) $site->opening_status,
            'ready_at' => $site->ready_at === null ? null : CarbonImmutable::parse($site->ready_at, 'UTC')->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'version' => (int) $site->version, 'can_manage_opening' => $opening, 'opening_draft' => $opening ? $draft : null];
    }

    private function bound(Connection $db, Builder $query): void
    {
        if ($db->query()->fromSub($query->reorder()->select('id')->limit(self::LIMIT + 1), 'site_management_limit')->count() > self::LIMIT) {
            throw new DomainError('SITE_MANAGEMENT_SOURCE_LIMIT', 'Danh sách sạp hoặc bản nháp tồn đầu vượt 20.000 bản ghi; hãy thu hẹp tìm kiếm.', 422);
        }
    }
}
