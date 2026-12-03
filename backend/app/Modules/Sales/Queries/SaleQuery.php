<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Models\ReturnFinancialResolution;
use App\Models\Sale;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\InventoryFilters;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Corrections\Queries\SettlementCorrectionQuery;
use App\Modules\Payments\Refunds\Queries\RefundQuery;
use App\Modules\Sales\Resources\SaleResource;
use App\Modules\Sales\SalesAccess;
use App\Support\Http\PageParameters;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class SaleQuery
{
    public function __construct(private SalesAccess $reads, private Access $access, private ReadSnapshot $snapshot, private SaleResource $resource, private InventoryFilters $times) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function filters(array $input, bool $allowAllSites = false): array
    {
        foreach (array_keys($input) as $field) {
            if (! in_array($field, ['site_id', 'shift_id', 'business_period_id', 'seller_id', 'customer_id', 'sale_kind', 'search', 'from_at', 'to_at', 'page', 'per_page'], true)) {
                throw ValidationException::withMessages([$field => 'Bộ lọc đơn bán không được hỗ trợ.']);
            }
        }
        $values = Validator::make($input, ['site_id' => [$allowAllSites ? 'nullable' : 'required', 'uuid'], 'shift_id' => ['nullable', 'uuid'], 'business_period_id' => ['nullable', 'uuid'],
            'seller_id' => ['nullable', 'uuid'], 'customer_id' => ['nullable', 'uuid'], 'sale_kind' => ['nullable', Rule::in(['RETAIL', 'WHOLESALE'])],
            'search' => ['nullable', 'string', 'max:100'], 'from_at' => ['nullable', 'string'], 'to_at' => ['nullable', 'string']])->validate();
        foreach (['from_at', 'to_at'] as $field) {
            if (isset($values[$field])) {
                $values[$field] = $this->times->instant($values[$field], $field)->format('Y-m-d\TH:i:s.u\Z');
            }
        }
        if (isset($values['from_at'], $values['to_at']) && $values['from_at'] > $values['to_at']) {
            throw ValidationException::withMessages(['to_at' => 'Mốc kết thúc phải từ mốc bắt đầu trở đi.']);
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
            $this->reads->site($actor, $siteId);
        }
        if (isset($filters['customer_id'])) {
            foreach ($siteIds as $siteId) {
                $this->access->authorize($actor, 'customers.view', $siteId);
            }
        }

        return $this->snapshot->run(function () use ($actor, $filters, $page, $siteIds): array {
            $query = Sale::on('mysql_report')->with(['site', 'shift', 'period', 'seller'])->whereIn('site_id', $siteIds);
            foreach (['shift_id', 'business_period_id', 'seller_id', 'customer_id', 'sale_kind'] as $field) {
                if (isset($filters[$field])) {
                    $query->where($field, $filters[$field]);
                }
            }
            foreach (['from_at' => '>=', 'to_at' => '<='] as $field => $operator) {
                if (isset($filters[$field])) {
                    $query->where('posted_at', $operator, str_replace(['T', 'Z'], [' ', ''], $filters[$field]));
                }
            }
            if (($filters['search'] ?? '') !== '') {
                $search = '%'.str_replace(['=', '%', '_'], ['==', '=%', '=_'], $filters['search']).'%';
                $query->whereRaw("CONVERT(code USING utf8mb4) LIKE ? ESCAPE '='", [$search]);
            }
            if (collect($siteIds)->every(fn (string $siteId): bool => $this->access->allows($actor, 'customers.view', $siteId))) {
                $query->with('customer');
            }
            $rows = $query->orderByDesc('posted_at')->orderBy('id')->paginate($page->perPage, ['*'], 'page', $page->page);

            return ['data' => array_values($rows->getCollection()->map(fn (Sale $sale) => $this->resource->summary($actor, $sale))->all()), 'total' => $rows->total()];
        });
    }

    /** @return array<string, mixed> */
    public function show(User $actor, string $id): array
    {
        return $this->snapshot->run(function () use ($actor, $id): array {
            $result = $this->resource->make($actor, Sale::on('mysql_report')->with(['site', 'shift', 'period', 'seller'])->findOrFail($id));
            if (config('crm.schema_profile') === 'full' && ($result['receipt_id'] ?? null) !== null
                && $this->access->allows($actor, 'payments.view', $result['site_id'])) {
                $result['settlement'] = app(SettlementCorrectionQuery::class)->receiptInSnapshot($actor, $result['receipt_id']);
            }
            if (config('crm.schema_profile') === 'full' && $this->access->allows($actor, 'payments.view', $result['site_id'])) {
                $financial = [];
                foreach (ReturnFinancialResolution::on('mysql_report')->where('sale_id', $id)->where('site_id', $result['site_id'])->orderBy('id')->get(['id']) as $resolution) {
                    $entry = app(RefundQuery::class)->resolutionInSnapshot($actor, $resolution->id);
                    $financial[$entry['source_kind'].'|'.$entry['source_id']] = array_intersect_key($entry,
                        array_flip(['id', 'code', 'status', 'effective_financial_status', 'refund_amount', 'debt_cancel_amount']));
                }
                $result['financial_resolutions'] = $financial;
                $result['financial_permissions'] = ['register' => $this->access->allows($actor, 'refund.approve', $result['site_id'])];
            }

            return $result;
        });
    }
}
