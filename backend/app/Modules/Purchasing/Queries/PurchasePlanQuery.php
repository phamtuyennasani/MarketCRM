<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Queries;

use App\Models\PurchasePlan;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Purchasing\PurchasingAccess;
use App\Modules\Purchasing\Resources\PurchasePlanResource;
use App\Support\Http\PageParameters;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class PurchasePlanQuery
{
    public function __construct(private PurchasingAccess $reads, private Access $access, private ReadSnapshot $snapshot, private PurchasePlanResource $resource) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function filters(array $input): array
    {
        foreach (array_keys($input) as $field) {
            if (! in_array($field, ['site_id', 'status', 'search', 'supplier_id', 'product_id', 'expected_from', 'expected_to', 'page', 'per_page'], true)) {
                throw ValidationException::withMessages([$field => 'Bộ lọc không được hỗ trợ.']);
            }
        }

        return Validator::make($input, ['site_id' => ['required', 'uuid'],
            'status' => ['nullable', Rule::in(['DRAFT', 'SENT', 'PARTIAL', 'RECEIVED', 'CLOSED_SHORT', 'CANCELLED'])],
            'search' => ['nullable', 'string', 'max:100'], 'supplier_id' => ['nullable', 'uuid'], 'product_id' => ['nullable', 'uuid'],
            'expected_from' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:9999-12-31'],
            'expected_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:9999-12-31', Rule::when(isset($input['expected_from']) && $input['expected_from'] !== '', 'after_or_equal:expected_from')],
        ])->validate();
    }

    /** @param array<string, mixed> $filters
     * @return array{data: list<array<string, mixed>>, total: int}
     */
    public function listing(User $actor, array $filters, PageParameters $page): array
    {
        $this->reads->planSite($actor, $filters['site_id']);
        if (isset($filters['supplier_id'])) {
            $this->access->authorize($actor, 'suppliers.view', $filters['site_id']);
        }

        return $this->snapshot->run(function () use ($actor, $filters, $page): array {
            $query = PurchasePlan::on('mysql_report')->with('site')->where('site_id', $filters['site_id'])
                ->when($filters['status'] ?? null, fn ($query, $value) => $query->where('status', $value))
                ->when($filters['supplier_id'] ?? null, fn ($query, $value) => $query->where('supplier_id', $value))
                ->when($filters['product_id'] ?? null, fn ($query, $value) => $query->whereHas('lines', fn ($lines) => $lines->where('product_id', $value)))
                ->when($filters['expected_from'] ?? null, fn ($query, $value) => $query->where('expected_date', '>=', $value))
                ->when($filters['expected_to'] ?? null, fn ($query, $value) => $query->where('expected_date', '<=', $value));
            if (($filters['search'] ?? '') !== '') {
                $search = '%'.str_replace(['=', '%', '_'], ['==', '=%', '=_'], $filters['search']).'%';
                $query->whereRaw("CONVERT(code USING utf8mb4) LIKE ? ESCAPE '='", [$search]);
            }
            $rows = $query->orderByDesc('expected_date')->orderBy('id')->paginate($page->perPage, ['*'], 'page', $page->page);

            return ['data' => array_values($rows->getCollection()->map(fn (PurchasePlan $plan) => $this->resource->summary($actor, $plan))->all()), 'total' => $rows->total()];
        });
    }

    /** @return array<string, mixed> */
    public function show(User $actor, string $id): array
    {
        return $this->snapshot->run(fn () => $this->resource->make($actor, PurchasePlan::on('mysql_report')->with('site')->findOrFail($id)));
    }
}
