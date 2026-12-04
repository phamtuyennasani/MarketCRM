<?php

namespace Tests\Feature\Core\Inventory;

use App\Livewire\Inventory\ConditionChanges\Index as ConditionIndex;
use App\Livewire\Inventory\Counts\Index as CountIndex;
use App\Livewire\Inventory\Opening\Index as OpeningIndex;
use App\Livewire\Inventory\Stock\Index as StockIndex;
use App\Livewire\Inventory\Waste\Index as WasteIndex;
use App\Models\Lot;
use App\Models\Permission;
use App\Models\Reason;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockCount;
use App\Models\StockMovement;
use App\Models\User;
use App\Modules\Inventory\Actions\BeginStockCount;
use App\Modules\Inventory\Actions\ChangeStockCondition;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\PostWaste;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Shifts\Actions\OpenShift;
use App\Support\Clock\Clock;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Feature\Core\StockCounts\StockCountTestCase;
use Tests\Unit\Shared\FrozenClock;

class AuthorizedReadSitesTest extends StockCountTestCase
{
    public function test_inventory_lists_ignore_operating_context_and_filter_authorized_history_without_writes(): void
    {
        [$b, $private] = $this->sitesWithStock(documents: true);
        $b->update(['is_active' => false]);
        $reader = $this->reader([$this->site, $b]);
        $this->actingAs($reader)->withSession(['crm.site_id' => $this->site->id]);
        $claims = RequestResult::query()->count();
        $movements = StockMovement::query()->count();
        foreach ([StockIndex::class, OpeningIndex::class, WasteIndex::class, ConditionIndex::class, CountIndex::class] as $component) {
            $page = Livewire::test($component)->assertSet('siteFilter', '')->assertDontSee($private->code)
                ->assertViewHas('records', fn (LengthAwarePaginator $rows): bool => count(array_unique(array_column($rows->items(), 'site_id'))) === 2)
                ->set('siteFilter', strtoupper($b->id))->assertSet('siteFilter', $b->id)
                ->assertViewHas('records', fn (LengthAwarePaginator $rows): bool => array_unique(array_column($rows->items(), 'site_id')) === [$b->id]);
            $this->assertSame($this->site->id, session('crm.site_id'));
            $page->set('siteFilter', '')->assertViewHas('records', fn (LengthAwarePaginator $rows): bool => count(array_unique(array_column($rows->items(), 'site_id'))) === 2);
        }
        $this->assertSame($claims, RequestResult::query()->count());
        $this->assertSame($movements, StockMovement::query()->count());
        $this->get('/crm/stock?site_id='.$b->id)->assertOk()->assertSee('READ-LOT-B')->assertDontSee('READ-LOT-C');
        $stock = Livewire::test(StockIndex::class)->set('tab', 'movements')
            ->assertViewHas('records', fn (LengthAwarePaginator $rows): bool => $rows->total() === 8);
        $this->app->instance(Clock::class, new FrozenClock(app(Clock::class)->now()->modify('+2 minutes')));
        $stock->set('tab', 'balances')->set('asOf', '2026-12-02T17:01:00')
            ->assertViewHas('records', fn (LengthAwarePaginator $rows): bool => $rows->total() === 4);
    }

    public function test_each_explicit_unassigned_inventory_filter_is_forbidden_and_grants_are_rechecked(): void
    {
        [$b, $private] = $this->sitesWithStock();
        $reader = $this->reader([$this->site, $b]);
        $this->actingAs($reader)->withSession(['crm.site_id' => $this->site->id]);
        foreach ([StockIndex::class, OpeningIndex::class, WasteIndex::class, ConditionIndex::class, CountIndex::class] as $component) {
            Livewire::test($component)->set('siteFilter', $private->id)->assertForbidden();
        }
        $page = Livewire::test(StockIndex::class);
        $reader->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'stock.view')->sole()->id);
        $page->call('$refresh')->assertForbidden();
        $this->get('/crm/stock/market')->assertForbidden();
    }

    public function test_stock_pagination_spans_the_authorized_union_and_resets_when_filter_changes(): void
    {
        [$b] = $this->sitesWithStock(quantities: array_fill(0, 11, '1'));
        $this->actingAs($this->reader([$this->site, $b]))->withSession(['crm.site_id' => $this->site->id]);
        Livewire::test(StockIndex::class)->assertViewHas('records', fn (LengthAwarePaginator $rows): bool => $rows->total() === 22 && count($rows->items()) === 20)
            ->call('gotoPage', 2)->assertViewHas('records', fn (LengthAwarePaginator $rows): bool => $rows->currentPage() === 2 && count($rows->items()) === 2)
            ->set('siteFilter', $b->id)->assertViewHas('records', fn (LengthAwarePaginator $rows): bool => $rows->total() === 11 && $rows->currentPage() === 1);
    }

    public function test_count_read_filter_never_retargets_the_prepared_write(): void
    {
        [$b] = $this->sitesWithStock();
        $this->actor->sites()->detach(Site::query()->where('code', 'READ-C')->sole());
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $page = Livewire::test(CountIndex::class)->set('siteFilter', $b->id)->set('beginSiteId', $this->site->id)->call('prepareBegin')
            ->assertSet('siteId', $this->site->id)->assertSet('beginPrepared', true);
        $this->assertSame($this->site->id, $page->get('lastInput')['site_id']);
        $page->call('begin')->assertHasNoErrors()->assertRedirect();
        $this->assertSame($this->site->id, StockCount::query()->sole()->site_id);
        $this->assertSame('OPEN', Shift::query()->where('site_id', $b->id)->sole()->status);
    }

    /** @param list<string> $quantities
     * @return array{Site, Site}
     */
    private function sitesWithStock(bool $documents = false, array $quantities = ['8']): array
    {
        Queue::fake();
        $this->stock($quantities);
        $period = Shift::query()->findOrFail($this->shift)->business_period_id;
        $entries = [[$this->site, $this->lots[0]->id, $this->shift]];
        $others = [];
        foreach (['B' => '7', 'C' => '11'] as $suffix => $qty) {
            $site = Site::factory()->create(['code' => 'READ-'.$suffix]);
            $this->actor->sites()->attach($site);
            $lines = [['lot_code' => 'READ-LOT-'.$suffix, 'product_id' => $this->product->id, 'condition' => 'SELLABLE', 'qty' => $qty, 'origin_received_at' => '2026-11-20T01:00:00Z']];
            if ($suffix === 'B' && count($quantities) > 1) {
                $lines = array_map(fn (int $index): array => [...$lines[0], 'lot_code' => 'READ-LOT-B-'.$index, 'qty' => '1'], range(1, 11));
                $qty = '11';
            }
            $opening = app(SaveOpeningBalance::class)->handle($this->actor, 'read-opening-'.$suffix, ['site_id' => $site->id, 'code' => 'READ-OPEN-'.$suffix,
                'opening_at' => '2026-12-01T16:00:00Z', 'count_confirmed' => true, 'counted_total_qty' => $qty,
                'lines' => $lines]);
            app(PostOpeningBalance::class)->handle($this->actor, 'read-post-'.$suffix, ['opening_balance_id' => $opening['document_id'], 'version' => 1]);
            $shift = app(OpenShift::class)->handle($this->actor, 'read-open-'.$suffix, ['site_id' => $site->id, 'business_period_id' => $period]);
            $entries[] = [$site, Lot::query()->where('opening_balance_id', $opening['document_id'])->orderBy('id')->firstOrFail()->id, $shift['document_id']];
            $others[] = $site;
        }
        if ($documents) {
            $reason = Reason::factory()->create(['type' => 'WASTE']);
            foreach ($entries as [$site, $lotId, $shiftId]) {
                app(PostWaste::class)->handle($this->actor, 'read-waste-'.$site->id, ['site_id' => $site->id, 'expected_shift_id' => $shiftId,
                    'lines' => [['lot_id' => $lotId, 'condition' => 'SELLABLE', 'qty' => '1', 'reason_id' => $reason->id]]]);
                app(ChangeStockCondition::class)->handle($this->actor, 'read-hold-'.$site->id, ['site_id' => $site->id, 'expected_shift_id' => $shiftId,
                    'from_condition' => 'SELLABLE', 'to_condition' => 'HOLD', 'reason' => 'Đối chiếu bộ lọc điểm', 'lines' => [['lot_id' => $lotId, 'qty' => '1']]]);
                app(BeginStockCount::class)->handle($this->actor, 'read-count-'.$site->id, ['site_id' => $site->id, 'expected_shift_id' => $shiftId,
                    'version' => Shift::query()->findOrFail($shiftId)->version]);
            }
        }

        return [$others[0], $others[1]];
    }

    /** @param list<Site> $sites */
    private function reader(array $sites): User
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->whereIn('code', ['stock.view', 'shifts.view'])->pluck('id'));
        $user->roles()->attach($role);
        $user->sites()->attach(array_map(fn (Site $site): string => $site->id, $sites));

        return $user;
    }
}
