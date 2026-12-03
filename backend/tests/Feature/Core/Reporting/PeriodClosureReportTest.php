<?php

namespace Tests\Feature\Core\Reporting;

use App\Models\BusinessPeriod;
use App\Models\Shift;
use App\Models\ShiftCloseSnapshot;
use App\Models\Site;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Reporting\Queries\ReportQuery;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CloseBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\Actions\OpenShift;
use App\Modules\Shifts\Actions\SkipPeriodSite;
use App\Support\Clock\Clock;
use DateTimeImmutable;
use Tests\Unit\Shared\FrozenClock;

class PeriodClosureReportTest extends ValuationTestCase
{
    public function test_ac66_late_site_keeps_its_old_period_while_another_sells_in_the_next_and_closure_excludes_skipped_and_unready_sites(): void
    {
        $first = $this->site;
        $second = Site::factory()->create();
        $skipped = Site::factory()->create();
        $unready = Site::factory()->create(['opening_status' => 'NOT_READY']);
        $this->actor->sites()->attach([$second->id, $skipped->id, $unready->id]);
        $this->openingAt($second, '4', 'B');
        $this->openingAt($skipped, '0', 'C');
        $this->stock(['10']);
        $firstShift = $this->shift;
        $oldId = Shift::query()->findOrFail($firstShift)->business_period_id;
        $old = BusinessPeriod::query()->findOrFail($oldId);
        app(SkipPeriodSite::class)->handle($this->actor, 'ac66-skip', ['business_period_id' => $oldId,
            'site_id' => $skipped->id, 'version' => $old->version, 'reason' => 'Điểm C xác nhận nghỉ trong kỳ']);
        $this->site = $second;
        $this->shift = app(OpenShift::class)->handle($this->actor, 'ac66-b-old', ['site_id' => $second->id, 'business_period_id' => $oldId])['document_id'];
        $secondOldShift = $this->shift;
        $this->closeCount($this->approveCount($this->saveCount($this->beginCount('ac66-b-count-begin'), key: 'ac66-b-count-save')), 'ac66-b-count-close');
        $secondSnapshot = ShiftCloseSnapshot::query()->where('shift_id', $secondOldShift)->sole()->getRawOriginal();
        $next = app(CreateBusinessPeriod::class)->handle($this->actor, 'ac66-next', ['start_date' => '2026-12-03', 'end_date' => '2026-12-04']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'ac66-next-active', ['business_period_id' => $next['document_id'], 'version' => 1]);
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-03T11:00:00Z')));
        $this->shift = app(OpenShift::class)->handle($this->actor, 'ac66-b-new', ['site_id' => $second->id, 'business_period_id' => $next['document_id']])['document_id'];
        $secondNewShift = $this->shift;
        $this->postSale($this->confirmed($this->input('1')), 'ac66-b-sale');
        $this->site = $first;
        $this->shift = $firstShift;
        $this->postSale($this->confirmed($this->input('2')), 'ac66-a-sale');
        $sites = [$first->id, $second->id, $skipped->id, $unready->id];
        $previous = $this->periodReport($oldId, $sites);
        $current = $this->periodReport($next['document_id'], $sites);
        $states = array_column($previous['sites'], 'state', 'site_id');
        $this->assertSame('OPEN', $states[$first->id]);
        $this->assertSame('CLOSED', $states[$second->id]);
        $this->assertSame('SKIPPED', $states[$skipped->id]);
        $this->assertSame('NOT_OPERATING', $states[$unready->id]);
        $this->assertSame('1/2', $previous['summary']['closure']['ratio_label']);
        $this->assertSame('INCOMPLETE', $previous['summary']['closure']['status']);
        $this->assertSame(1, $previous['summary']['orders_count']);
        $this->assertSame('30000', $previous['summary']['net_sales_amount']);
        $this->assertSame(1, $current['summary']['orders_count']);
        $this->assertSame('15000', $current['summary']['net_sales_amount']);
        $this->assertSame('11.000', $previous['summary']['stock']['system_stock_qty']);
        $this->assertSame($previous['as_of'], $current['as_of']);
        $this->assertSame('CLOSING', $old->fresh()->status);
        $this->assertSame('ACTIVE', BusinessPeriod::query()->findOrFail($next['document_id'])->status);
        $this->assertSame($oldId, Shift::query()->findOrFail($firstShift)->business_period_id);
        $this->assertSame($next['document_id'], Shift::query()->findOrFail($secondNewShift)->business_period_id);
        $this->assertSame($secondSnapshot, ShiftCloseSnapshot::query()->where('shift_id', $secondOldShift)->sole()->getRawOriginal());
        $this->closeCount($this->approveCount($this->saveCount($this->beginCount('ac66-a-count-begin'), key: 'ac66-a-count-save')), 'ac66-a-count-close');
        $closed = $this->periodReport($oldId, $sites);
        $this->assertSame('2/2', $closed['summary']['closure']['ratio_label']);
        $this->assertSame('COMPLETE', $closed['summary']['closure']['status']);
        app(CloseBusinessPeriod::class)->handle($this->actor, 'ac66-close-old', ['business_period_id' => $oldId, 'version' => $old->fresh()->version]);
        $this->assertSame('CLOSED', $old->fresh()->status);
        $this->assertSame('OPEN', Shift::query()->findOrFail($secondNewShift)->status);
        $this->assertSame($secondSnapshot, ShiftCloseSnapshot::query()->where('shift_id', $secondOldShift)->sole()->getRawOriginal());
        $this->artisan('crm:reconcile-inventory')->assertExitCode(0);
    }

    private function openingAt(Site $site, string $quantity, string $code): void
    {
        $opening = app(SaveOpeningBalance::class)->handle($this->actor, 'ac66-opening-'.$code, [
            'site_id' => $site->id, 'code' => 'AC66-OPENING-'.$code, 'opening_at' => '2026-12-01T16:00:00Z',
            'count_confirmed' => true, 'counted_total_qty' => $quantity,
            'lines' => $quantity === '0' ? [] : [['lot_code' => 'AC66-LOT-'.$code, 'product_id' => $this->product->id,
                'condition' => 'SELLABLE', 'qty' => $quantity, 'origin_received_at' => '2026-12-01T15:00:00Z']],
        ]);
        app(PostOpeningBalance::class)->handle($this->actor, 'ac66-opening-post-'.$code, ['opening_balance_id' => $opening['document_id'], 'version' => 1]);
    }

    /** @param list<string> $sites
     * @return array<string,mixed>
     */
    private function periodReport(string $periodId, array $sites): array
    {
        return app(ReportQuery::class)->read($this->actor, 'dashboard', ['site_ids' => $sites, 'business_period_id' => $periodId, 'include_costs' => false]);
    }
}
