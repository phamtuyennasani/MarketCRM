<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Queries;

use App\Models\StockConditionChange;
use App\Models\User;
use App\Models\WasteDocument;
use App\Modules\Inventory\Resources\StockDocumentResource;
use App\Modules\Inventory\StockCountAccess;
use App\Support\Http\PageParameters;

final class StockDocumentQuery
{
    public function __construct(private StockCountAccess $reads, private ReadSnapshot $snapshot, private StockOperationFilters $parser, private StockDocumentResource $resource) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function filters(array $input, bool $allowAllSites = false): array
    {
        return $this->parser->parse($input, false, $allowAllSites);
    }

    /** @param array<string, mixed> $filters
     * @return array{data: list<array<string, mixed>>, total: int}
     */
    public function listing(User $actor, string $kind, array $filters, PageParameters $page): array
    {
        return $this->listingForSites($actor, $kind, [$filters['site_id']], $filters, $page);
    }

    /**
     * @param  list<string>  $siteIds
     * @param  array<string, mixed>  $filters
     * @return array{data: list<array<string, mixed>>, total: int}
     */
    public function listingForSites(User $actor, string $kind, array $siteIds, array $filters, PageParameters $page): array
    {
        abort_if($siteIds === [], 403);
        foreach ($siteIds as $siteId) {
            $this->reads->site($actor, $siteId);
        }

        return $this->snapshot->run(function () use ($actor, $kind, $siteIds, $filters, $page): array {
            $query = $kind === 'waste' ? WasteDocument::on('mysql_report') : StockConditionChange::on('mysql_report');
            $query->with(['site', 'period'])->whereIn('site_id', $siteIds);
            foreach (['shift_id', 'business_period_id'] as $field) {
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

            return ['data' => array_values($rows->getCollection()->map(fn (WasteDocument|StockConditionChange $document) => $this->resource->summary($actor, $document))->all()), 'total' => $rows->total()];
        });
    }

    /** @return array<string, mixed> */
    public function show(User $actor, string $kind, string $id): array
    {
        return $this->snapshot->run(function () use ($actor, $kind, $id): array {
            $query = $kind === 'waste' ? WasteDocument::on('mysql_report') : StockConditionChange::on('mysql_report');

            return $this->resource->make($actor, $query->with(['site', 'period'])->findOrFail($id));
        });
    }
}
