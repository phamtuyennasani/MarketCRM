<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Queries;

use App\Models\CashCount;
use App\Models\CashHandover;
use App\Models\CashHandoverLine;
use App\Models\Shift;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\CashClose\Services\CashCountState;
use App\Modules\Payments\CashClose\Services\CashHandoverState;
use App\Modules\Payments\PaymentRuntime;
use App\Support\Http\PageParameters;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Frozen count facts and live handover facts have separate, permission-scoped DTOs. */
final class CashCloseQuery
{
    public function __construct(private PaymentRuntime $runtime, private Access $access, private CashWorkflowReadAccess $reads,
        private ReadSnapshot $snapshots, private CashCountState $counts, private CashHandoverState $handovers) {}

    /** @param array<string,mixed> $input
     * @param  list<string>|null  $siteIds  Server-selected scope; never accepted from HTTP input.
     * @return array<string,mixed>
     */
    public function counts(User $actor, array $input, ?array $siteIds = null): array
    {
        $this->runtime->assertFull();
        $filters = $this->filters($input, ['DRAFT', 'SUBMITTED', 'APPROVED', 'POSTED', 'CANCELLED'], $siteIds !== null);
        $selected = $this->selectedSites($filters, $siteIds);
        $this->listScope($actor, $selected);
        $page = PageParameters::fromArray($input);

        return $this->snapshots->run(function () use ($actor, $filters, $page, $selected): array {
            $this->listScope($actor, $selected);
            $query = CashCount::on('mysql_report')->whereIn('site_id', $selected);
            if (isset($filters['status'])) {
                $query->where('status', $filters['status']);
            }
            $total = (clone $query)->count();
            $data = [];
            foreach ($query->orderByDesc('started_at')->orderByDesc('id')->forPage($page->page, $page->perPage)->get() as $count) {
                $data[] = $this->countResource($actor, $this->counts->read($count));
            }

            return $this->page($data, $total, $page);
        });
    }

    /** @return array<string,mixed> */
    public function count(User $actor, string $id): array
    {
        $this->runtime->assertFull();

        return $this->snapshots->run(function () use ($actor, $id): array {
            $count = CashCount::on('mysql_report')->whereKey($id)->firstOrFail();
            $this->reads->full($actor, $count->site_id);

            return $this->countResource($actor, $this->counts->read($count));
        });
    }

    /** No count is materialized by opening the cash tab.
     * @return array<string,mixed>
     */
    public function shift(User $actor, string $id): array
    {
        $this->runtime->assertFull();

        return $this->snapshots->run(function () use ($actor, $id): array {
            $shift = Shift::on('mysql_report')->whereKey($id)->firstOrFail(['id', 'site_id', 'status', 'version', 'operating_mode']);
            $this->reads->full($actor, $shift->site_id);
            $count = CashCount::on('mysql_report')->where('shift_id', $shift->id)->orderByDesc('started_at')->orderByDesc('id')->first();

            return [...$shift->only(['id', 'site_id', 'status', 'version', 'operating_mode']),
                'cash_count' => $count === null ? null : $this->countResource($actor, $this->counts->read($count))];
        });
    }

    /** @param array<string,mixed> $input
     * @param  list<string>|null  $siteIds  Server-selected scope; never accepted from HTTP input.
     * @return array<string,mixed>
     */
    public function handovers(User $actor, array $input, ?array $siteIds = null): array
    {
        $this->runtime->assertFull();
        $filters = $this->filters($input, ['DRAFT', 'SENT'], $siteIds !== null);
        $selected = $this->selectedSites($filters, $siteIds);
        $this->listScope($actor, $selected, 'cash.handover');
        $page = PageParameters::fromArray($input);

        return $this->snapshots->run(function () use ($actor, $filters, $page, $selected): array {
            $scope = $this->listScope($actor, $selected, 'cash.handover');
            $query = CashHandover::on('mysql_report')->whereIn('site_id', $selected);
            if ($scope['restricted'] !== []) {
                $query->where(fn (Builder $query) => $query->whereIn('site_id', $scope['full'])
                    ->orWhereIn('id', CashHandoverLine::on('mysql_report')->select('handover_id')->whereIn('site_id', $scope['restricted'])
                        ->where(fn (Builder $parties) => $parties->where('giver_id', $actor->id)->orWhere('recipient_id', $actor->id)->orWhere('custody_holder_id', $actor->id))));
            }
            if (isset($filters['status'])) {
                $query->where('status', $filters['status']);
            }
            $total = (clone $query)->count();
            $data = [];
            foreach ($query->orderByDesc('created_at')->orderByDesc('id')->forPage($page->page, $page->perPage)->get(['id']) as $handover) {
                $data[] = $this->handoverInSnapshot($actor, $handover->id);
            }

            return $this->page($data, $total, $page);
        });
    }

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handover(User $actor, string $id, array $input = []): array
    {
        $this->runtime->assertFull();
        if (array_diff(array_keys($input), ['page', 'per_page']) !== []) {
            throw ValidationException::withMessages(['filters' => 'Bộ lọc lịch sử bàn giao không được hỗ trợ.']);
        }
        $page = PageParameters::fromArray($input);

        return $this->snapshots->run(fn (): array => $this->handoverInSnapshot($actor, $id, $page));
    }

    /** Direct line URLs cannot widen the visible handover to other receivers.
     * @return array<string,mixed>
     */
    public function line(User $actor, string $id): array
    {
        $this->runtime->assertFull();

        return $this->snapshots->run(function () use ($actor, $id): array {
            $line = CashHandoverLine::on('mysql_report')->whereKey($id)->firstOrFail(['id', 'handover_id', 'site_id', 'giver_id', 'recipient_id', 'custody_holder_id']);
            $this->reads->related($actor, $line->site_id, 'cash.handover', [$line->giver_id, $line->recipient_id, $line->custody_holder_id]);
            $handover = $this->handoverInSnapshot($actor, $line->handover_id);
            foreach ($handover['lines'] as $entry) {
                if ($entry['id'] === $id) {
                    return [...$entry, 'handover_id' => $handover['id'], 'handover_code' => $handover['code'],
                        'receipts' => array_values(array_filter($handover['receipts'], fn (array $r): bool => $r['handover_line_id'] === $id)),
                        'resolutions' => array_values(array_filter($handover['resolutions'], fn (array $r): bool => $r['handover_line_id'] === $id))];
                }
            }
            abort(404);
        });
    }

    /** @param array<string,mixed> $graph
     * @return array<string,mixed>
     */
    private function countResource(User $actor, array $graph): array
    {
        $row = $graph['count'];
        $this->reads->full($actor, $row['site_id']);

        return [...CashCloseResource::fields($row, ['id', 'code', 'site_id', 'cash_session_id', 'shift_id', 'business_period_id', 'stock_count_id',
            'status', 'version', 'created_by', 'started_at', 'cutoff_at', 'cutoff_sequence', 'cutoff_cash_version', 'expected_amount',
            'counted_amount', 'difference_amount', 'denominations', 'reason', 'counted_by', 'counted_at', 'submitted_by', 'submitted_at',
            'approved_by', 'approved_at', 'approved_version', 'returned_by', 'returned_at', 'return_reason', 'cancelled_by', 'cancelled_at',
            'cancel_reason', 'posted_by', 'posted_at', 'shift_close_snapshot_id']),
            'shift_status' => $graph['shift']['status'], 'shift_version' => $graph['shift']['version'],
            'stock_count_status' => $graph['stock_count']['status'], 'stock_count_version' => $graph['stock_count']['version'],
            'source_totals' => CashCloseResource::fields($graph['cutoff']['totals'], ['opening_amount', 'retained_receipts_amount', 'funding_amount',
                'actual_payout_amount', 'actual_remittance_amount', 'applied_same_origin_correction_delta']),
            'permissions' => ['save' => $row['status'] === 'DRAFT' && $this->access->allows($actor, 'cash.count', $row['site_id']),
                'submit' => $row['status'] === 'DRAFT' && $this->access->allows($actor, 'cash.count', $row['site_id']),
                'approve' => $row['status'] === 'SUBMITTED' && $this->access->allows($actor, 'cash.count.approve', $row['site_id']),
                'return' => $row['status'] === 'SUBMITTED' && $this->access->allows($actor, 'cash.count.approve', $row['site_id']),
                'create_handover' => $row['status'] === 'POSTED' && $this->access->allows($actor, 'cash.handover', $row['site_id'])]];
    }

    /** @return array<string,mixed> */
    private function handoverInSnapshot(User $actor, string $id, ?PageParameters $page = null): array
    {
        $page ??= PageParameters::fromArray(['per_page' => 20]);
        $header = CashHandover::on('mysql_report')->whereKey($id)->firstOrFail();
        $parties = [];
        foreach (CashHandoverLine::on('mysql_report')->where('handover_id', $id)->get(['giver_id', 'recipient_id', 'custody_holder_id']) as $line) {
            array_push($parties, $line->giver_id, $line->recipient_id, $line->custody_holder_id);
        }
        $full = $this->reads->related($actor, $header->site_id, 'cash.handover', $parties);
        $graph = $this->handovers->read($header);
        $row = $graph['handover'];
        $lines = [];
        foreach ($graph['lines'] as $line) {
            if (! $full && ! in_array($actor->id, [$line['giver_id'], $line['recipient_id'], $line['custody_holder_id']], true)) {
                continue;
            }
            $write = $this->access->allows($actor, 'cash.handover', $row['site_id']);
            $lines[] = [...CashCloseResource::fields($line, ['id', 'site_id', 'line_no', 'line_depth', 'parent_line_id', 'destination_type',
                'giver_id', 'recipient_id', 'custody_holder_id', 'amount_sent', 'accepted_amount', 'documented_amount', 'outstanding_amount', 'status', 'version']),
                'permissions' => ['receive' => $row['status'] === 'SENT' && $write && $actor->id === $line['recipient_id'] && $line['destination_type'] !== 'RETAINED',
                    'dispute' => $row['status'] === 'SENT' && $write && $actor->id === $line['recipient_id'] && $line['destination_type'] !== 'RETAINED',
                    'release' => $row['status'] === 'SENT' && $write && $line['destination_type'] === 'RETAINED' && $actor->id === $line['custody_holder_id'],
                    'resolve' => $row['status'] === 'SENT' && $this->access->allows($actor, 'cash.handover.resolve', $row['site_id'])]];
        }
        $lineIds = array_column($lines, 'id');
        $receipts = [];
        foreach ($graph['receipts'] as $receipt) {
            if (in_array($receipt['handover_line_id'], $lineIds, true)) {
                $entry = CashCloseResource::fields($receipt, ['id', 'code', 'handover_line_id', 'destination_type', 'giver_id', 'receiver_id',
                    'accepted_amount', 'confirmed_by', 'confirmed_at', 'evidence_note', 'same_keeper_recount', 'status', 'version', 'cash_source_id']);
                $entry['source_use'] = null;
                foreach ($graph['source_uses'] as $use) {
                    if ($receipt['cash_source_id'] !== null && $use['cash_source_id'] === $receipt['cash_source_id']) {
                        $entry['source_use'] = CashCloseResource::fields($use, ['id', 'cash_source_id', 'cash_session_id', 'shift_id', 'purpose', 'amount', 'status', 'posted_at']);
                    }
                }
                $receipts[] = $entry;
            }
        }
        $resolutions = [];
        foreach ($graph['resolutions'] as $resolution) {
            if (in_array($resolution['handover_line_id'], $lineIds, true)) {
                $resolutions[] = CashCloseResource::fields($resolution, ['id', 'code', 'handover_line_id', 'resolution_kind', 'amount',
                    'responsible_user_id', 'reason', 'evidence_note', 'actor_id', 'decided_at', 'version']);
            }
        }
        $history = [...array_map(fn (array $r): array => ['kind' => 'receipt', 'at' => $r['confirmed_at'], 'row' => $r], $receipts),
            ...array_map(fn (array $r): array => ['kind' => 'resolution', 'at' => $r['decided_at'], 'row' => $r], $resolutions)];
        usort($history, fn (array $a, array $b): int => strcmp($b['at'], $a['at']) ?: strcmp($b['row']['id'], $a['row']['id']));
        $total = count($history);
        $history = array_slice($history, ($page->page - 1) * $page->perPage, $page->perPage);
        $receipts = array_values(array_map(fn (array $h): array => $h['row'], array_filter($history, fn (array $h): bool => $h['kind'] === 'receipt')));
        $resolutions = array_values(array_map(fn (array $h): array => $h['row'], array_filter($history, fn (array $h): bool => $h['kind'] === 'resolution')));
        $resource = [...CashCloseResource::fields($row, ['id', 'code', 'site_id', 'status', 'version', 'created_by', 'created_at', 'sent_by', 'sent_at']),
            'lines' => $lines, 'receipts' => $receipts, 'resolutions' => $resolutions,
            'history_meta' => ['current_page' => $page->page, 'per_page' => $page->perPage, 'total' => $total, 'last_page' => max(1, (int) ceil($total / $page->perPage))],
            'permissions' => ['full_view' => $full, 'save' => $full && $row['status'] === 'DRAFT' && $this->access->allows($actor, 'cash.handover', $row['site_id']),
                'send' => $full && $row['status'] === 'DRAFT' && $this->access->allows($actor, 'cash.handover', $row['site_id'])]];
        if ($full) {
            $resource += CashCloseResource::fields($row, ['counted_amount', 'source_cash_count_id', 'source_cash_session_id', 'source_shift_id', 'source_period_id']);
            $resource['cash_count'] = $this->countResource($actor, $graph['count']);
            $resource['draft_lines'] = array_map(fn (array $line): array => CashCloseResource::fields($line, ['destination_type', 'recipient_id', 'amount']), $graph['draft_lines']);
        }

        return $resource;
    }

    /** @param array<string,mixed> $input
     * @param  list<string>  $statuses
     * @return array<string,mixed>
     */
    private function filters(array $input, array $statuses, bool $internalScope = false): array
    {
        if (array_diff(array_keys($input), ['site_id', 'status', 'page', 'per_page']) !== []) {
            throw ValidationException::withMessages(['filters' => 'Bộ lọc kiểm đếm hoặc bàn giao không được hỗ trợ.']);
        }

        return Validator::make($input, ['site_id' => [$internalScope ? 'prohibited' : 'required', 'uuid'], 'status' => ['nullable', Rule::in($statuses)]])->validate();
    }

    /** @param array<string,mixed> $filters
     * @param  list<string>|null  $siteIds
     * @return list<string>
     */
    private function selectedSites(array $filters, ?array $siteIds): array
    {
        if ($siteIds !== null) {
            return $siteIds;
        }
        $siteId = $filters['site_id'] ?? null;
        if (! is_string($siteId)) {
            throw ValidationException::withMessages(['site_id' => 'Chọn sạp để xem chứng từ.']);
        }

        return [strtolower($siteId)];
    }

    /** Recheck current grants before and within the reporting snapshot.
     * @param  list<string>  $siteIds
     * @return array{full:list<string>,restricted:list<string>}
     */
    private function listScope(User $actor, array $siteIds, ?string $relatedPermission = null): array
    {
        $scope = $this->access->siteAccess($actor, activeOnly: false);
        $full = $scope->sitesWith(['cash.view'])->modelKeys();
        $related = $relatedPermission === null ? [] : $scope->sitesWith([$relatedPermission])->modelKeys();
        if ($siteIds === [] || array_diff($siteIds, [...$full, ...$related]) !== []) {
            throw new AuthorizationException('Bạn không có quyền xem chứng từ tại một hoặc nhiều sạp đã chọn.');
        }

        return ['full' => array_values(array_intersect($siteIds, $full)),
            'restricted' => array_values(array_diff($siteIds, $full))];
    }

    /** @param list<array<string,mixed>> $data
     * @return array<string,mixed>
     */
    private function page(array $data, int $total, PageParameters $page): array
    {
        return ['data' => $data, 'meta' => ['current_page' => $page->page, 'per_page' => $page->perPage,
            'total' => $total, 'last_page' => max(1, (int) ceil($total / $page->perPage))]];
    }
}
