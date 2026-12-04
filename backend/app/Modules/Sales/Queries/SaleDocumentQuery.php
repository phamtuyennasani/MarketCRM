<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Models\ReturnFinancialResolution;
use App\Models\SaleCorrection;
use App\Models\SaleReturn;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Refunds\Queries\RefundQuery;
use App\Modules\Sales\Resources\SaleDocumentResource;
use App\Modules\Sales\SalesAccess;
use App\Support\Http\PageParameters;
use Illuminate\Auth\Access\AuthorizationException;

final class SaleDocumentQuery
{
    public function __construct(
        private SalesAccess $reads,
        private Access $access,
        private ReadSnapshot $snapshot,
        private SaleDocumentFilters $parser,
        private SaleDocumentResource $resource,
    ) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function filters(array $input, bool $corrections = false, bool $allowAllSites = false): array
    {
        return $this->parser->parse($input, $corrections, $allowAllSites);
    }

    /** @param array<string, mixed> $filters
     * @param  list<string>|null  $siteIds  Explicit current CRM read scope; null preserves the single-site API.
     * @return array{data: list<array<string, mixed>>, total: int}
     */
    public function listing(User $actor, string $kind, array $filters, PageParameters $page, ?array $siteIds = null): array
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

        return $this->snapshot->run(function () use ($actor, $kind, $filters, $page, $siteIds): array {
            $query = $kind === 'return' ? SaleReturn::on('mysql_report') : SaleCorrection::on('mysql_report');
            $query->with(['site', 'period', 'sale.period', 'creator', 'poster'])->whereIn('site_id', $siteIds)->where('status', 'POSTED');
            foreach (['sale_id', 'shift_id', 'business_period_id', ...($kind === 'correction' ? ['type'] : [])] as $field) {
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
            $rows = $query->orderByDesc('posted_at')->orderBy('id')->paginate($page->perPage, ['*'], 'page', $page->page);

            return ['data' => array_values($rows->getCollection()->map(fn (SaleReturn|SaleCorrection $document) => $this->resource->summary($actor, $document))->all()), 'total' => $rows->total()];
        });
    }

    /** @return array<string, mixed> */
    public function show(User $actor, string $kind, string $id): array
    {
        return $this->snapshot->run(function () use ($actor, $kind, $id): array {
            $query = $kind === 'return' ? SaleReturn::on('mysql_report') : SaleCorrection::on('mysql_report');

            $result = $this->resource->make($actor, $query->with(['site', 'period', 'sale.period', 'creator', 'poster'])->where('status', 'POSTED')->findOrFail($id));
            if ($kind === 'return' && $this->access->allows($actor, 'payments.view', $result['site_id'])) {
                $resolution = ReturnFinancialResolution::on('mysql_report')
                    ->where('site_id', $result['site_id'])
                    ->where('source_kind', 'RETURN')
                    ->where('source_id', $id)
                    ->first(['id']);
                $result['financial_resolution'] = $resolution !== null
                    ? app(RefundQuery::class)->resolutionInSnapshot($actor, $resolution->id)
                    : null;
            }

            return $result;
        });
    }
}
