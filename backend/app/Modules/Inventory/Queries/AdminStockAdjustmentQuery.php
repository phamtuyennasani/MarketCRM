<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Queries;

use App\Models\AdminStockAdjustment;
use App\Models\AdminStockAdjustmentLine;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Support\Http\PageParameters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class AdminStockAdjustmentQuery
{
    public function __construct(private Access $access, private ReadSnapshot $snapshots) {}

    /**
     * @param  list<string>  $siteIds
     * @param  array<string, mixed>  $input
     * @return array{data: list<array<string, mixed>>, total: int, filters: array<string, mixed>}
     */
    public function index(User $actor, array $siteIds, array $input, PageParameters $page): array
    {
        $this->access->authorizeSites($actor, 'stock.view', $siteIds);
        $filters = $this->filters($input);

        return $this->snapshots->run(function () use ($siteIds, $filters, $page): array {
            $query = AdminStockAdjustment::on('mysql_report')
                ->with(['site', 'actor', 'reason', 'lines.lot', 'lines.product'])
                ->whereIn('site_id', $siteIds);
            if ($filters['lot_id'] !== null) {
                $query->whereHas('lines', fn (Builder $q) => $q->where('lot_id', $filters['lot_id']));
            }
            if ($filters['product_id'] !== null) {
                $query->whereHas('lines', fn (Builder $q) => $q->where('product_id', $filters['product_id']));
            }
            if ($filters['from_at'] !== null) {
                $query->where('posted_at', '>=', str_replace(['T', 'Z'], [' ', ''], $filters['from_at']));
            }
            if ($filters['to_at'] !== null) {
                $query->where('posted_at', '<=', str_replace(['T', 'Z'], [' ', ''], $filters['to_at']));
            }
            $rows = $query->orderByDesc('posted_at')->orderByDesc('id')->paginate($page->perPage, ['*'], 'page', $page->page);

            return [
                'data' => array_values($rows->getCollection()->map(fn (AdminStockAdjustment $doc): array => $this->serialize($doc))->all()),
                'total' => $rows->total(),
                'filters' => $filters,
            ];
        });
    }

    /** @return array<string, mixed> */
    public function show(User $actor, string $id): array
    {
        $observed = AdminStockAdjustment::query()->select(['id', 'site_id'])->findOrFail($id);
        $this->access->authorize($actor, 'stock.view', $observed->site_id);

        return $this->snapshots->run(function () use ($actor, $id): array {
            $doc = AdminStockAdjustment::on('mysql_report')
                ->with(['site', 'actor', 'reason', 'referenceAdjustment', 'lines.lot', 'lines.product'])
                ->findOrFail($id);
            $this->access->authorize($actor, 'stock.view', $doc->site_id);

            return $this->serialize($doc);
        });
    }

    /** @return array<string, mixed> */
    private function serialize(AdminStockAdjustment $doc): array
    {
        return [
            'id' => $doc->id,
            'code' => $doc->code,
            'site_id' => $doc->site_id,
            'site' => $doc->site->only(['id', 'code', 'name']),
            'reason_id' => $doc->reason_id,
            'reason' => $doc->reason?->only(['id', 'code', 'name']),
            'reason_text' => $doc->reason_text,
            'notes' => $doc->notes,
            'reference_adjustment_id' => $doc->reference_adjustment_id,
            'status' => $doc->status,
            'version' => $doc->version,
            'posted_by' => $doc->actor->only(['id', 'name', 'username']),
            'posted_at' => $doc->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'lines' => $doc->lines->sortBy('line_no')->values()->map(fn (AdminStockAdjustmentLine $line): array => [
                'id' => $line->id,
                'line_no' => $line->line_no,
                'lot_id' => $line->lot_id,
                'lot_code' => $line->lot->lot_code,
                'product' => $line->product->only(['id', 'code', 'name']),
                'condition' => $line->condition,
                'qty_before' => $line->qty_before,
                'qty_delta' => $line->qty_delta,
                'qty_after' => $line->qty_after,
                'lot_balance_version_before' => $line->lot_balance_version_before,
                'source_basis' => $line->source_basis,
                'notes' => $line->notes,
            ])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{site_id: string|null, product_id: string|null, lot_id: string|null, from_at: string|null, to_at: string|null}
     */
    private function filters(array $input): array
    {
        $filtered = array_diff_key($input, array_flip(['page', 'per_page']));
        if (array_diff(array_keys($filtered), ['site_id', 'product_id', 'lot_id', 'from_at', 'to_at']) !== []) {
            throw ValidationException::withMessages(['filters' => 'Bộ lọc không được hỗ trợ.']);
        }
        $values = Validator::make($filtered, [
            'site_id' => ['nullable', 'uuid'],
            'product_id' => ['nullable', 'uuid'],
            'lot_id' => ['nullable', 'uuid'],
            'from_at' => ['nullable', 'date'],
            'to_at' => ['nullable', 'date'],
        ])->validate();

        return [
            'site_id' => $values['site_id'] ?? null,
            'product_id' => $values['product_id'] ?? null,
            'lot_id' => $values['lot_id'] ?? null,
            'from_at' => $values['from_at'] ?? null,
            'to_at' => $values['to_at'] ?? null,
        ];
    }
}
