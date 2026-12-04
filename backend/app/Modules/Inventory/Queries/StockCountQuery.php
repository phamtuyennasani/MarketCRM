<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Queries;

use App\Models\StockCount;
use App\Models\User;
use App\Modules\Inventory\Resources\StockCountResource;
use App\Modules\Inventory\StockCountAccess;
use App\Support\Http\PageParameters;

final class StockCountQuery
{
    public function __construct(private StockCountAccess $reads, private ReadSnapshot $snapshot, private StockOperationFilters $parser, private StockCountResource $resource) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function filters(array $input, bool $allowAllSites = false): array
    {
        return $this->parser->parse($input, true, $allowAllSites);
    }

    /** @param array<string, mixed> $filters
     * @return array{data: list<array<string, mixed>>, total: int}
     */
    public function listing(User $actor, array $filters, PageParameters $page): array
    {
        return $this->listingForSites($actor, [$filters['site_id']], $filters, $page);
    }

    /**
     * @param  list<string>  $siteIds
     * @param  array<string, mixed>  $filters
     * @return array{data: list<array<string, mixed>>, total: int}
     */
    public function listingForSites(User $actor, array $siteIds, array $filters, PageParameters $page): array
    {
        abort_if($siteIds === [], 403);
        foreach ($siteIds as $siteId) {
            $this->reads->site($actor, $siteId);
        }

        return $this->snapshot->run(function () use ($actor, $siteIds, $filters, $page): array {
            $query = StockCount::on('mysql_report')->with(['site', 'shift', 'period', 'creator'])->whereIn('site_id', $siteIds);
            foreach (['shift_id', 'business_period_id', 'status'] as $field) {
                if (isset($filters[$field])) {
                    $query->where($field, $filters[$field]);
                }
            }
            foreach (['from_at' => '>=', 'to_at' => '<='] as $field => $operator) {
                if (isset($filters[$field])) {
                    $query->where('cutoff_at', $operator, str_replace(['T', 'Z'], [' ', ''], $filters[$field]));
                }
            }
            if (($filters['search'] ?? '') !== '') {
                $search = '%'.str_replace(['=', '%', '_'], ['==', '=%', '=_'], $filters['search']).'%';
                $query->whereRaw("CONVERT(code USING utf8mb4) LIKE ? ESCAPE '='", [$search]);
            }
            $rows = $query->orderByDesc('cutoff_at')->orderBy('id')->paginate($page->perPage, ['*'], 'page', $page->page);

            return ['data' => array_values($rows->getCollection()->map(fn (StockCount $count) => $this->resource->summary($actor, $count))->all()), 'total' => $rows->total()];
        });
    }

    /** @return array<string, mixed> */
    public function show(User $actor, string $id): array
    {
        return $this->snapshot->run(fn () => $this->resource->make($actor, StockCount::on('mysql_report')->with(['site', 'shift', 'period', 'creator'])->findOrFail($id)));
    }
}
