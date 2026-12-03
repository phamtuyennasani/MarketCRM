<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Queries;

use App\Models\Transfer;
use App\Models\TransferDiscrepancy;
use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Transfers\Resources\TransferResource;
use App\Modules\Transfers\TransfersAccess;
use App\Support\Http\PageParameters;
use Illuminate\Auth\Access\AuthorizationException;

final class TransferQuery
{
    public function __construct(private TransfersAccess $reads, private ReadSnapshot $snapshot, private TransferFilters $parser, private TransferResource $resource) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function filters(array $input, bool $discrepancies = false, bool $allowAllSites = false): array
    {
        return $this->parser->parse($input, $discrepancies, $allowAllSites);
    }

    /** @param array<string, mixed> $filters
     * @param  list<string>|null  $siteIds  Explicit current CRM read scope; null preserves the single-site API.
     * @return array{data:list<array<string,mixed>>,total:int}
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
            $this->reads->viewSite($actor, $siteId);
        }

        return $this->snapshot->run(function () use ($actor, $filters, $page, $siteIds): array {
            $query = Transfer::on('mysql_report')->with(['sourceSite', 'destinationSite', 'creator', 'dispatcher', 'dispatchPeriod'])
                ->where(function ($scope) use ($filters, $siteIds): void {
                    $direction = $filters['direction'] ?? 'ALL';
                    if ($direction === 'OUTGOING') {
                        $scope->whereIn('source_site_id', $siteIds);
                    } elseif ($direction === 'INCOMING') {
                        $scope->whereIn('destination_site_id', $siteIds);
                    } else {
                        $scope->whereIn('source_site_id', $siteIds)->orWhereIn('destination_site_id', $siteIds);
                    }
                });
            foreach (['status', 'source_site_id', 'destination_site_id'] as $field) {
                if (isset($filters[$field])) {
                    $query->where($field, $filters[$field]);
                }
            }
            foreach (['product_id', 'lot_id'] as $field) {
                if (isset($filters[$field])) {
                    $query->whereHas('lines', fn ($line) => $line->where($field, $filters[$field]));
                }
            }
            foreach (['from_at' => '>=', 'to_at' => '<='] as $field => $operator) {
                if (isset($filters[$field])) {
                    $query->where('created_at', $operator, str_replace(['T', 'Z'], [' ', ''], $filters[$field]));
                }
            }
            if (($filters['search'] ?? '') !== '') {
                $search = '%'.str_replace(['=', '%', '_'], ['==', '=%', '=_'], $filters['search']).'%';
                $query->whereRaw("CONVERT(code USING utf8mb4) LIKE ? ESCAPE '='", [$search]);
            }
            $rows = $query->orderByDesc('created_at')->orderBy('id')->paginate($page->perPage, ['*'], 'page', $page->page);

            return ['data' => array_values($rows->getCollection()->map(fn (Transfer $transfer): array => $this->resource->summary($actor, $transfer))->values()->all()), 'total' => $rows->total()];
        });
    }

    /** @return array<string, mixed> */
    public function show(User $actor, string $id): array
    {
        return $this->snapshot->run(fn (): array => $this->resource->make($actor, Transfer::on('mysql_report')->findOrFail($id)));
    }

    /** @param array<string, mixed> $filters
     * @param  list<string>|null  $siteIds  Explicit current CRM read scope; null preserves the single-site API.
     * @return array{data:list<array<string,mixed>>,total:int}
     */
    public function discrepancies(User $actor, array $filters, PageParameters $page, ?array $siteIds = null): array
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
            $this->reads->viewSite($actor, $siteId);
        }

        return $this->snapshot->run(function () use ($actor, $filters, $page, $siteIds): array {
            $query = TransferDiscrepancy::on('mysql_report')->with('transfer')->whereHas('transfer', fn ($transfer) => $transfer
                ->where(fn ($scope) => $scope->whereIn('source_site_id', $siteIds)->orWhereIn('destination_site_id', $siteIds)));
            foreach (['type', 'status', 'transfer_id', 'product_id', 'lot_id'] as $field) {
                if (isset($filters[$field])) {
                    $query->where($field, $filters[$field]);
                }
            }
            foreach (['from_at' => '>=', 'to_at' => '<='] as $field => $operator) {
                if (isset($filters[$field])) {
                    $query->where('created_at', $operator, str_replace(['T', 'Z'], [' ', ''], $filters[$field]));
                }
            }
            if (($filters['search'] ?? '') !== '') {
                $search = '%'.str_replace(['=', '%', '_'], ['==', '=%', '=_'], $filters['search']).'%';
                $query->whereHas('transfer', fn ($transfer) => $transfer->whereRaw("CONVERT(code USING utf8mb4) LIKE ? ESCAPE '='", [$search]));
            }
            $rows = $query->orderByDesc('created_at')->orderBy('id')->paginate($page->perPage, ['*'], 'page', $page->page);

            return ['data' => array_values($rows->getCollection()->map(fn (TransferDiscrepancy $discrepancy): array => $this->resource->discrepancy($actor, $discrepancy))->values()->all()), 'total' => $rows->total()];
        });
    }

    /** @return array<string, mixed> */
    public function discrepancy(User $actor, string $id): array
    {
        return $this->snapshot->run(fn (): array => $this->resource->discrepancy($actor, TransferDiscrepancy::on('mysql_report')->findOrFail($id)));
    }
}
