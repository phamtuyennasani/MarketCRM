<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Queries;

use App\Models\Lot;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Services\CostDueDate;
use App\Modules\Inventory\Services\LotCostAccess;
use App\Support\Http\PageParameters;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class LotCostQuery
{
    public function __construct(private Access $access, private ReadSnapshot $snapshot, private CostDueDate $due) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function filters(array $input): array
    {
        foreach (array_keys($input) as $field) {
            if (! in_array($field, ['site_id', 'status', 'search', 'product_id', 'supplier_id', 'from_date', 'to_date', 'overdue', 'page', 'per_page'], true)) {
                throw ValidationException::withMessages([$field => 'Bộ lọc giá nhập không được hỗ trợ.']);
            }
        }

        $values = Validator::make($input, [
            'site_id' => ['required', 'uuid'], 'status' => ['sometimes', Rule::in(['PENDING', 'KNOWN', 'ALL'])],
            'search' => ['nullable', 'string', 'max:100'], 'product_id' => ['nullable', 'uuid'],
            'supplier_id' => ['nullable', 'uuid'], 'from_date' => ['nullable', 'date_format:Y-m-d'], 'to_date' => ['nullable', 'date_format:Y-m-d'],
            'overdue' => ['sometimes', 'boolean'],
        ])->validate() + ['status' => 'PENDING', 'search' => '', 'overdue' => false];
        if (isset($values['from_date'], $values['to_date']) && $values['from_date'] > $values['to_date']) {
            throw ValidationException::withMessages(['to_date' => 'Ngày đến phải từ ngày bắt đầu trở đi.']);
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{data: list<array<string, mixed>>, total: int}
     */
    public function listing(User $actor, array $filters, PageParameters $page): array
    {
        $site = $filters['site_id'];
        $this->authorize($actor, $site);
        if (isset($filters['supplier_id'])) {
            $this->access->authorize($actor, 'suppliers.view', $site);
        }

        return $this->snapshot->run(function (Connection $db) use ($actor, $site, $filters, $page): array {
            $query = $db->table('lots')->join('products', 'products.id', '=', 'lots.product_id')
                ->where(fn (Builder $scope) => $this->related($scope, $site))
                ->when($filters['status'] !== 'ALL', fn (Builder $q) => $q->where('lots.cost_status', $filters['status']))
                ->when($filters['search'] ?? null, fn (Builder $q, string $s) => $q->where(fn (Builder $w) => $w->where('lots.lot_code', 'like', '%'.$s.'%')->orWhere('products.name', 'like', '%'.$s.'%')))
                ->when($filters['product_id'] ?? null, fn (Builder $q, string $id) => $q->where('lots.product_id', $id))
                ->when($filters['supplier_id'] ?? null, fn (Builder $q, string $id) => $q->where('lots.supplier_id', $id))
                ->when($filters['from_date'] ?? null, fn (Builder $q, string $date) => $q->where('lots.received_local_date', '>=', $date))
                ->when($filters['to_date'] ?? null, fn (Builder $q, string $date) => $q->where('lots.received_local_date', '<=', $date))
                ->select(['lots.*', 'products.name as product_name', 'products.code as product_code']);
            if ($filters['overdue']) {
                // The saved timezone/due date is authoritative, including lots with no stock.
                $query->where('lots.cost_status', 'PENDING')->whereNotNull('lots.cost_due_date');
                $ids = (clone $query)->get()->filter(fn ($lot) => $this->due->isPastDue($lot->cost_due_date, $lot->cost_due_timezone))->pluck('id');
                $query->whereIn('lots.id', $ids);
            }
            $rows = $query->orderBy('lots.cost_due_date')->orderBy('lots.lot_code')->orderBy('lots.id')->paginate($page->perPage, ['*'], 'page', $page->page);
            $ids = $rows->getCollection()->pluck('id')->all();
            $stockAllowed = $this->access->allows($actor, 'stock.view', $site);
            $stats = $stockAllowed ? $db->table('stock_movements as m')->join('stock_locations as p', 'p.id', '=', 'm.location_id')
                ->whereIn('m.lot_id', $ids)->where('p.type', 'SITE')->where('p.site_id', $site)->groupBy('m.lot_id')
                ->select('m.lot_id')->selectRaw("SUM(CASE WHEN m.event_type IN ('OPENING','SUPPLIER_RECEIPT') THEN m.qty_delta ELSE 0 END) AS received_qty, -SUM(CASE WHEN m.event_type IN ('SALE','SALE_VOID') THEN m.qty_delta ELSE 0 END) AS sold_qty, SUM(CASE WHEN m.event_type='SALE_RETURN' THEN m.qty_delta ELSE 0 END) AS returned_qty, -SUM(CASE WHEN m.event_type='WASTE' THEN m.qty_delta ELSE 0 END) AS waste_qty, SUM(m.qty_delta) AS stock_qty")->get()->keyBy('lot_id') : collect();
            $transitAllowed = $stockAllowed && $this->access->allows($actor, 'transfers.view', $site);
            $transit = $transitAllowed ? $db->table('stock_movements as m')->join('stock_locations as p', 'p.id', '=', 'm.location_id')->join('transfers as t', 't.id', '=', 'p.transfer_id')
                ->whereIn('m.lot_id', $ids)->where('p.type', 'TRANSIT')->where(fn ($q) => $q->where('t.source_site_id', $site)->orWhere('t.destination_site_id', $site))
                ->groupBy('m.lot_id')->select('m.lot_id')->selectRaw('SUM(m.qty_delta) AS qty')->pluck('qty', 'lot_id') : collect();
            $data = [];
            foreach ($rows as $lot) {
                $cost = $this->access->allows($actor, 'costs.view', $site) && $lot->current_cost_version_id
                    ? $db->table('lot_cost_versions')->where('id', $lot->current_cost_version_id)->first() : null;
                $entry = ['id' => $lot->id, 'lot_code' => $lot->lot_code, 'site_id' => $site,
                    'product' => ['id' => $lot->product_id, 'code' => $lot->product_code, 'name' => $lot->product_name],
                    'version' => (int) $lot->version, 'cost_status' => $lot->cost_status, 'cost_due_date' => $lot->cost_due_date,
                    'overdue' => $lot->cost_status === 'PENDING' && $this->due->isPastDue($lot->cost_due_date, $lot->cost_due_timezone),
                    'can_manage' => $this->access->allows($actor, 'costs.manage', $site),
                    'unit_cost' => $cost?->unit_cost, 'cost_version' => $cost ? (int) $cost->version : null];
                $entry['received_local_date'] = $lot->received_local_date;
                if ($this->access->allows($actor, 'suppliers.view', $site)) {
                    $supplier = $lot->supplier_id ? $db->table('suppliers')->where('id', $lot->supplier_id)->first(['id', 'code', 'name']) : null;
                    $entry['supplier'] = $supplier ? (array) $supplier : null;
                }
                if ($stockAllowed) {
                    $total = $stats->get($lot->id);
                    foreach (['received_qty', 'sold_qty', 'returned_qty', 'waste_qty', 'stock_qty'] as $field) {
                        $entry[$field] = (string) BigDecimal::of($total->{$field} ?? '0')->toScale(3);
                    }
                    if ($transitAllowed) {
                        $entry['transit_qty'] = (string) BigDecimal::of($transit->get($lot->id) ?? '0')->toScale(3);
                    }
                }
                $data[] = $entry;
            }

            return ['data' => $data, 'total' => $rows->total()];
        });
    }

    /** @return array<string, mixed> */
    public function show(User $actor, string $id, string $site): array
    {
        $this->authorize($actor, $site);

        return $this->snapshot->run(function (Connection $db) use ($actor, $id, $site): array {
            $lot = Lot::on($db->getName())->with('product')->findOrFail($id);
            abort_unless(app(LotCostAccess::class)->related($lot, $site, $db->getName()), 404);
            $history = [];
            if ($this->access->allows($actor, 'costs.view', $site)) {
                $history = $db->table('lot_cost_versions as costs')->join('users', 'users.id', '=', 'costs.recorded_by')
                    ->where('costs.lot_id', $id)->orderByDesc('costs.version')
                    ->get(['costs.id', 'costs.version', 'costs.unit_cost', 'costs.reason', 'costs.recorded_at', 'users.name as actor_name'])
                    ->map(fn ($row) => [...(array) $row, 'version' => (int) $row->version,
                        'recorded_at' => CarbonImmutable::parse($row->recorded_at, 'UTC')->format('Y-m-d\TH:i:s.u\Z')])->all();
            }
            $request = $lot->current_cost_version_id ? $db->table('lot_valuation_requests')->where('cost_version_id', $lot->current_cost_version_id)->first() : null;

            return ['id' => $lot->id, 'lot_code' => $lot->lot_code, 'site_id' => $site, 'version' => $lot->version,
                'product_name' => $lot->product->name, 'cost_status' => $lot->cost_status,
                'cost_due_date' => $lot->cost_due_date?->format('Y-m-d'), 'history' => $history,
                'can_manage' => $this->access->allows($actor, 'costs.manage', $site),
                'can_view' => $this->access->allows($actor, 'costs.view', $site), 'valuation_status' => $request?->status];
        });
    }

    private function authorize(User $actor, string $site): void
    {
        if (! $this->access->allows($actor, 'costs.view', $site) && ! $this->access->allows($actor, 'costs.manage', $site)) {
            throw new AuthorizationException('Bạn không có quyền giá nhập tại điểm này.');
        }
    }

    private function related(Builder $query, string $site): void
    {
        $query->whereExists(fn (Builder $q) => $q->selectRaw('1')->from('opening_balances')->whereColumn('opening_balances.id', 'lots.opening_balance_id')->where('opening_balances.site_id', $site)->where('opening_balances.status', 'POSTED'))
            ->orWhereExists(fn (Builder $q) => $q->selectRaw('1')->from('goods_receipt_lines as rl')->join('goods_receipts as r', 'r.id', '=', 'rl.goods_receipt_id')->whereColumn('rl.id', 'lots.origin_receipt_line_id')->where('r.site_id', $site)->where('r.status', 'POSTED'))
            ->orWhereExists(fn (Builder $q) => $q->selectRaw('1')->from('stock_movements as m')->whereColumn('m.lot_id', 'lots.id')->where('m.site_id', $site));
    }
}
