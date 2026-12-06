<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Support\Clock\Clock;
use DateTimeZone;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use stdClass;

/** ST-004 calendar projection. It reads no counts, financial records or shift actor data. */
final readonly class BusinessPeriodsReadModel
{
    public function __construct(private BusinessPeriodsAccess $access, private ReadSnapshot $snapshot, private Clock $clock) {}

    /** @param array{page:int,period_id:?string,participant_page:int} $filters
     * @return array<string,mixed>
     */
    public function read(User $actor, array $filters): array
    {
        $scope = $this->access->scope($actor);
        $asOf = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
        $result = $this->snapshot->run(function (Connection $db) use ($filters, $scope, $asOf): array {
            $visible = $this->periods($db, $scope);
            $columns = ['p.id', 'p.code', 'p.label', 'p.start_date', 'p.end_date', 'p.status', 'p.version'];
            $page = (clone $visible)->orderByDesc('p.start_date')->orderBy('p.id')
                ->paginate(5, $columns, 'page', $filters['page']);
            if ($filters['period_id'] !== null) {
                $selected = (clone $visible)->where('p.id', $filters['period_id'])->first($columns);
                abort_if($selected === null, 404);
            } else {
                $selected = (clone $visible)->where('p.status', 'ACTIVE')->first($columns)
                    ?? (clone $visible)->orderByDesc('p.start_date')->orderBy('p.id')->first($columns);
            }
            $periodIds = array_values(array_unique([...array_map(static fn (stdClass $row): string => $row->id, $page->items()),
                ...($selected === null ? [] : [$selected->id])]));
            $progress = $this->progress($db, $scope, $periodIds);
            $rows = array_map(static fn (stdClass $row): array => ['id' => $row->id, 'code' => $row->code, 'label' => $row->label,
                'start_date' => $row->start_date, 'end_date' => $row->end_date, 'status' => $row->status, 'version' => (int) $row->version,
                'progress' => $progress[$row->id], 'can_manage' => $scope['manage']], $page->items());
            $participants = $selected === null ? null : $this->participants($db, $scope)->where('ps.business_period_id', $selected->id)
                ->orderBy('s.code')->orderBy('s.id')->paginate(4,
                    ['ps.site_id', 's.code as site_code', 's.name as site_name', 'ps.participation_status', 'ps.skip_reason', 'sh.id as shift_id', 'sh.status as shift_status'],
                    'participant_page', $filters['participant_page']);
            $participantRows = $participants === null ? [] : array_map(static fn (stdClass $row): array => [
                'site_id' => $row->site_id, 'site_code' => $row->site_code, 'site_name' => $row->site_name,
                'participation_status' => $row->participation_status, 'status' => match ($row->participation_status) {
                    'NOT_OPERATING' => 'NOT_OPERATING', 'SKIPPED' => 'SKIPPED', default => $row->shift_status ?? 'NOT_OPEN',
                },
                'skip_reason' => $row->skip_reason, 'shift_id' => $row->shift_id,
                'can_view_shift' => in_array($row->site_id, $scope['site_ids'], true),
            ], $participants->items());

            return ['as_of' => $asOf, 'capabilities' => ['manage' => $scope['manage']],
                'scope' => ['partial' => ! $scope['manage'], 'label' => 'Phạm vi quyền: Tất cả sạp được phân quyền',
                    'progress_label' => $scope['manage'] ? 'Tiến độ toàn kỳ' : 'Tiến độ theo sạp được phân quyền'],
                'periods' => ['rows' => $rows, 'pagination' => $this->pagination($page)],
                'selected_period_id' => $selected?->id,
                'participants' => ['period_id' => $selected?->id, 'label' => $selected?->label, 'rows' => $participantRows,
                    'pagination' => $participants === null ? ['page' => $filters['participant_page'], 'last_page' => 1, 'total' => 0, 'per_page' => 4] : $this->pagination($participants)]];
        });
        $this->access->assertCurrent($actor, $scope);

        return $result;
    }

    /** @param array{manage:bool,site_ids:list<string>} $scope */
    private function periods(Connection $db, array $scope): Builder
    {
        return $db->table('business_periods as p')->when(! $scope['manage'], static fn (Builder $query): Builder => $query
            ->whereExists(static fn (Builder $participants): Builder => $participants->selectRaw('1')->from('business_period_sites as visible')
                ->whereColumn('visible.business_period_id', 'p.id')->whereIn('visible.site_id', $scope['site_ids'])));
    }

    /** @param array{manage:bool,site_ids:list<string>} $scope */
    private function participants(Connection $db, array $scope): Builder
    {
        return $db->table('business_period_sites as ps')->join('sites as s', 's.id', '=', 'ps.site_id')
            ->leftJoin('shifts as sh', static fn ($join) => $join->on('sh.business_period_id', '=', 'ps.business_period_id')->on('sh.site_id', '=', 'ps.site_id'))
            ->when(! $scope['manage'], static fn (Builder $query): Builder => $query->whereIn('ps.site_id', $scope['site_ids']));
    }

    /** @param array{manage:bool,site_ids:list<string>} $scope
     * @param  list<string>  $periodIds
     * @return array<string,array<string,mixed>>
     */
    private function progress(Connection $db, array $scope, array $periodIds): array
    {
        if ($periodIds === []) {
            return [];
        }
        $participants = $this->participants($db, $scope)->whereIn('ps.business_period_id', $periodIds)->where('ps.participation_status', 'PARTICIPATING');
        $totals = (clone $participants)->groupBy('ps.business_period_id')->get(['ps.business_period_id', $db->raw('COUNT(*) AS participating_count'),
            $db->raw("SUM(CASE WHEN sh.status = 'CLOSED' THEN 1 ELSE 0 END) AS closed_count")])->keyBy('business_period_id');
        $waiting = (clone $participants)->where(static fn (Builder $query): Builder => $query->whereNull('sh.id')->orWhere('sh.status', '<>', 'CLOSED'))
            ->select(['ps.business_period_id', 's.name'])->selectRaw('ROW_NUMBER() OVER (PARTITION BY ps.business_period_id ORDER BY s.code, s.id) AS label_rank');
        $waitingLabels = $db->query()->fromSub($waiting, 'waiting')->where('label_rank', '<=', 2)->orderBy('business_period_id')->orderBy('label_rank')
            ->get()->groupBy('business_period_id');
        $result = [];
        foreach ($periodIds as $periodId) {
            $total = $totals->get($periodId);
            $participating = (int) ($total->participating_count ?? 0);
            $closed = (int) ($total->closed_count ?? 0);
            $labels = $waitingLabels->get($periodId)?->pluck('name')->all() ?? [];
            $result[$periodId] = ['participating_count' => $participating, 'closed_count' => $closed, 'waiting_count' => $participating - $closed,
                'waiting_site_labels' => $labels, 'waiting_more_count' => max(0, $participating - $closed - count($labels))];
        }

        return $result;
    }

    /** @param LengthAwarePaginator<int,stdClass> $page
     * @return array{page:int,last_page:int,total:int,per_page:int}
     */
    private function pagination(LengthAwarePaginator $page): array
    {
        return ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'per_page' => $page->perPage()];
    }
}
