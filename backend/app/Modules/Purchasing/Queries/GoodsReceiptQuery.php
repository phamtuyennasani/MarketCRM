<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Queries;

use App\Models\GoodsReceipt;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\InventoryFilters;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Purchasing\Resources\GoodsReceiptResource;
use App\Support\Http\PageParameters;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class GoodsReceiptQuery
{
    public function __construct(private Access $access, private ReadSnapshot $snapshot, private GoodsReceiptResource $resource, private InventoryFilters $times) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function filters(array $input, bool $allowAllSites = false): array
    {
        foreach (array_keys($input) as $field) {
            if (! in_array($field, ['site_id', 'plan_id', 'shift_id', 'search', 'has_discrepancy', 'from_at', 'to_at', 'page', 'per_page'], true)) {
                throw ValidationException::withMessages([$field => 'Bộ lọc không được hỗ trợ.']);
            }
        }
        $values = Validator::make($input, ['site_id' => [$allowAllSites ? 'nullable' : 'required', 'uuid'], 'plan_id' => ['nullable', 'uuid'], 'shift_id' => ['nullable', 'uuid'],
            'search' => ['nullable', 'string', 'max:100'], 'has_discrepancy' => ['nullable', 'boolean'],
            'from_at' => ['nullable', 'string'], 'to_at' => ['nullable', 'string']])->validate();
        foreach (['from_at', 'to_at'] as $field) {
            if (isset($values[$field])) {
                $values[$field] = $this->times->instant($values[$field], $field)->format('Y-m-d\TH:i:s.u\Z');
            }
        }
        if (isset($values['from_at'], $values['to_at']) && $values['from_at'] > $values['to_at']) {
            throw ValidationException::withMessages(['to_at' => 'Mốc kết thúc phải từ mốc bắt đầu trở đi.']);
        }
        if (isset($values['has_discrepancy'])) {
            $values['has_discrepancy'] = (bool) $values['has_discrepancy'];
        }

        return $values;
    }

    /** @param array<string, mixed> $filters
     * @param  list<string>|null  $siteIds  Explicit current CRM read scope; null preserves the single-site API.
     * @return array{data: list<array<string, mixed>>, total: int}
     */
    public function listing(User $actor, array $filters, PageParameters $page, ?array $siteIds = null): array
    {
        $siteIds ??= isset($filters['site_id']) ? [$filters['site_id']] : [];
        $siteIds = array_values(array_unique($siteIds));
        if (isset($filters['site_id'])) {
            $siteIds = array_values(array_intersect($siteIds, [$filters['site_id']]));
        }
        if ($siteIds === []) {
            throw new AuthorizationException;
        }
        foreach ($siteIds as $siteId) {
            $this->access->authorize($actor, 'goods-receipts.view', $siteId);
        }

        return $this->snapshot->run(function () use ($actor, $filters, $page, $siteIds): array {
            $query = GoodsReceipt::on('mysql_report')->with(['site', 'plan'])->whereIn('site_id', $siteIds)
                ->when($filters['plan_id'] ?? null, fn ($query, $value) => $query->where('purchase_plan_id', $value))
                ->when($filters['shift_id'] ?? null, fn ($query, $value) => $query->where('shift_id', $value))
                ->when($filters['from_at'] ?? null, fn ($query, $value) => $query->where('received_at', '>=', str_replace(['T', 'Z'], [' ', ''], $value)))
                ->when($filters['to_at'] ?? null, fn ($query, $value) => $query->where('received_at', '<=', str_replace(['T', 'Z'], [' ', ''], $value)));
            if (isset($filters['has_discrepancy'])) {
                $query->where('has_discrepancy', $filters['has_discrepancy']);
            }
            if (($filters['search'] ?? '') !== '') {
                $search = '%'.str_replace(['=', '%', '_'], ['==', '=%', '=_'], $filters['search']).'%';
                $query->whereRaw("CONVERT(code USING utf8mb4) LIKE ? ESCAPE '='", [$search]);
            }
            $rows = $query->orderByDesc('received_at')->orderBy('id')->paginate($page->perPage, ['*'], 'page', $page->page);

            return ['data' => array_values($rows->getCollection()->map(fn (GoodsReceipt $receipt) => $this->resource->summary($actor, $receipt))->all()), 'total' => $rows->total()];
        });
    }

    /** @return array<string, mixed> */
    public function show(User $actor, string $id): array
    {
        return $this->snapshot->run(fn () => $this->resource->make($actor, GoodsReceipt::on('mysql_report')->with(['site', 'plan'])->findOrFail($id)));
    }
}
