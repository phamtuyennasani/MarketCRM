<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\LotCostVersion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;

/** Logical completion is later than a source's business timestamp during a real command. */
final class DashboardSourceVisibility
{
    /** @param list<string> $sites */
    public function stockCoverage(Connection $db, array $sites, string $asOf): bool
    {
        $query = $db->table('stock_events as e')->where('e.posted_at', '<=', self::sql($asOf))
            ->whereExists(fn (Builder $q) => $q->selectRaw('1')->from('stock_movements as scoped_m')
                ->whereColumn('scoped_m.event_id', 'e.id')->whereIn('scoped_m.site_id', $sites));

        // A later completed claim is known, but is deliberately excluded by stockAt().
        return ! $query->whereNotExists(fn (Builder $q) => $this->stockClaim($q))->exists();
    }

    /** The stock report's event alias is e; callbacks never change its grouping or quantities. */
    public function stockAt(Builder $query, string $asOf): void
    {
        $query->where('e.posted_at', '<=', self::sql($asOf))
            ->whereExists(fn (Builder $q) => $this->stockClaim($q, $asOf));
    }

    private function stockClaim(Builder $query, ?string $asOf = null): Builder
    {
        return $query->selectRaw('1')->from('request_results as dashboard_claim')
            ->whereColumn('dashboard_claim.actor_user_id', 'e.actor_id')->whereNotNull('dashboard_claim.result_payload')
            ->whereNotNull('dashboard_claim.posted_at')
            ->when($asOf !== null, fn (Builder $q) => $q->where('dashboard_claim.posted_at', '<=', self::sql($asOf)))
            ->where(function (Builder $q): void {
                $q->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(dashboard_claim.result_payload, '$.stock_event_id')) = e.id")
                    ->orWhereRaw("JSON_UNQUOTE(JSON_EXTRACT(dashboard_claim.result_payload, '$.waste_event_id')) = e.id")
                    ->orWhereExists(fn (Builder $s) => $s->selectRaw('1')->from('shift_close_snapshots as dashboard_close')
                        ->whereColumn('dashboard_close.id', 'dashboard_claim.result_reference')
                        ->where('dashboard_claim.operation', 'shifts.close')
                        ->whereRaw('JSON_CONTAINS(dashboard_close.close_event_ids, JSON_QUOTE(e.id))'));
            });
    }

    /** @param EloquentBuilder<LotCostVersion> $query */
    public function costsAt(EloquentBuilder $query, string $asOf): void
    {
        $query->where(function (EloquentBuilder $versions) use ($asOf): void {
            $versions->whereExists(fn (Builder $q) => $q->selectRaw('1')->from('request_results as dashboard_cost_claim')
                ->whereColumn('dashboard_cost_claim.result_reference', 'lot_cost_versions.id')
                ->whereColumn('dashboard_cost_claim.actor_user_id', 'lot_cost_versions.recorded_by')
                ->where('dashboard_cost_claim.operation', 'inventory.lot-cost.post')->whereNotNull('dashboard_cost_claim.result_payload')
                ->where('dashboard_cost_claim.posted_at', '<=', self::sql($asOf)))
                ->orWhereExists(fn (Builder $q) => $q->selectRaw('1')->from('lots as dashboard_lot')
                    ->join('opening_balance_lines as dashboard_line', function ($join): void {
                        $join->on('dashboard_line.lot_id', '=', 'dashboard_lot.id')->on('dashboard_line.opening_balance_id', '=', 'dashboard_lot.opening_balance_id');
                    })->join('request_results as dashboard_open_claim', 'dashboard_open_claim.result_reference', '=', 'dashboard_lot.opening_balance_id')
                    ->whereColumn('dashboard_lot.id', 'lot_cost_versions.lot_id')->where('lot_cost_versions.version', 1)
                    ->whereColumn('dashboard_line.unit_cost', 'lot_cost_versions.unit_cost')
                    ->where('dashboard_open_claim.operation', 'inventory.opening.post')->whereNotNull('dashboard_open_claim.result_payload')
                    ->where('dashboard_open_claim.posted_at', '<=', self::sql($asOf)));
        });
    }

    private static function sql(?string $value): string
    {
        return CarbonImmutable::parse($value, 'UTC')->utc()->format('Y-m-d H:i:s.u');
    }
}
