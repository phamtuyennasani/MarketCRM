<?php

namespace Tests\Feature\Core\Sales;

use App\Livewire\Purchasing\Plans\Index as PlansIndex;
use App\Livewire\Purchasing\ReceiptsIndex;
use App\Livewire\Returns\Index as ReturnsIndex;
use App\Livewire\Sales\Corrections\Index as CorrectionsIndex;
use App\Livewire\Sales\Index as SalesIndex;
use App\Livewire\Shifts\Index as ShiftsIndex;
use App\Models\GoodsReceipt;
use App\Models\Permission;
use App\Models\PurchasePlan;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleCorrection;
use App\Models\SaleReturn;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockEvent;
use App\Models\User;
use App\Modules\Purchasing\Queries\GoodsReceiptQuery;
use App\Modules\Purchasing\Queries\PurchasePlanQuery;
use App\Modules\Sales\Queries\SaleDocumentQuery;
use App\Modules\Sales\Queries\SaleQuery;
use App\Modules\Transfers\Queries\TransferQuery;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class DocumentListScopeTest extends SalesTestCase
{
    public function test_sales_default_to_all_authorized_history_and_filter_without_changing_command_context(): void
    {
        $other = $this->assignedSite();
        $local = $this->saleAt($this->site, 'SCOPE-SALE-LOCAL');
        $historical = $this->saleAt($other, 'SCOPE-SALE-HISTORY');
        $hidden = $this->saleAt(Site::factory()->create(), 'SCOPE-SALE-HIDDEN');
        $other->update(['is_active' => false]);
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $before = [RequestResult::query()->count(), StockEvent::query()->count()];

        $component = Livewire::test(SalesIndex::class)->assertOk()->assertSee($local->code)->assertSee($historical->code)->assertDontSee($hidden->code)
            ->assertSee('Ngừng hoạt động')->assertViewHas('canCreate', true)->assertViewHas('records', fn ($rows) => $rows->total() === 2);
        $component->set('filterSiteId', $other->id)->assertSee($historical->code)->assertDontSee($local->code)->assertViewHas('canCreate', true)
            ->set('filterSiteId', '')->assertSee($local->code)->assertSee($historical->code);
        $this->assertSame($this->site->id, session('crm.site_id'));
        $this->assertSame($before, [RequestResult::query()->count(), StockEvent::query()->count()]);

        // The URL is a read filter even when the command context points elsewhere.
        $this->get(route('crm.sales.index', ['site_id' => $other->id]))->assertOk()->assertSee($historical->code)->assertDontSee($local->code);
        $this->withSession(['crm.site_id' => null]);
        Livewire::test(SalesIndex::class)->assertSee($local->code)->assertSee($historical->code)->assertViewHas('canCreate', false);
    }

    public function test_sales_use_one_global_order_and_page_across_sites_and_reset_page_on_local_filter(): void
    {
        $other = $this->assignedSite();
        $shifts = [Shift::factory()->closed()->create(['site_id' => $this->site->id]), Shift::factory()->closed()->create(['site_id' => $other->id])];
        $ids = [];
        for ($index = 0; $index < 23; $index++) {
            $sale = Sale::factory()->create(['shift_id' => $shifts[$index % 2]->id, 'code' => 'GLOBAL-PAGE-'.sprintf('%02d', $index),
                'posted_at' => '2026-12-02 09:'.sprintf('%02d', $index).':00.000000']);
            $ids[] = $sale->id;
        }
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $expected = array_reverse($ids);
        $component = Livewire::test(SalesIndex::class)->assertViewHas('records', fn (LengthAwarePaginator $rows) => $rows->total() === 23
            && array_column($rows->items(), 'id') === array_slice($expected, 0, 20));
        $component->call('gotoPage', 2)->assertViewHas('records', fn (LengthAwarePaginator $rows) => $rows->currentPage() === 2
            && array_column($rows->items(), 'id') === array_slice($expected, 20));
        $component->set('filterSiteId', $other->id)->assertViewHas('records', fn (LengthAwarePaginator $rows) => $rows->currentPage() === 1
            && $rows->total() === 11 && collect($rows->items())->every(fn ($entry) => $entry['site_id'] === $other->id));
    }

    public function test_return_and_correction_lists_share_all_site_scope_and_reject_explicit_unassigned_site(): void
    {
        $other = $this->assignedSite();
        $outsider = Site::factory()->create();
        foreach ([$this->site, $other, $outsider] as $index => $site) {
            // Header fixtures exercise list scoping, not financial posting acceptance.
            $sale = $this->saleAt($site, 'SOURCE-DOC-'.$index);
            SaleReturn::factory()->create(['sale_id' => $sale->id, 'code' => 'SCOPE-RETURN-'.$index]);
            SaleCorrection::factory()->price()->create(['sale_id' => $sale->id, 'code' => 'SCOPE-CORRECTION-'.$index]);
        }
        $other->update(['is_active' => false]);
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        foreach ([ReturnsIndex::class => 'SCOPE-RETURN-', CorrectionsIndex::class => 'SCOPE-CORRECTION-'] as $class => $code) {
            Livewire::test($class)->assertSee($code.'0')->assertSee($code.'1')->assertDontSee($code.'2')
                ->set('filterSiteId', $other->id)->assertSee($code.'1')->assertDontSee($code.'0')
                ->set('filterSiteId', $outsider->id)->assertForbidden();
        }
        $this->assertSame($this->site->id, session('crm.site_id'));
    }

    public function test_purchase_and_receipt_lists_include_inactive_history_and_recheck_assignment_on_filter_refresh(): void
    {
        $other = $this->assignedSite();
        $outsider = Site::factory()->create();
        foreach ([$this->site, $other, $outsider] as $index => $site) {
            $plan = PurchasePlan::factory()->sent()->create(['site_id' => $site->id, 'code' => 'SCOPE-PLAN-'.$index]);
            GoodsReceipt::factory()->create(['purchase_plan_id' => $plan->id, 'code' => 'SCOPE-RECEIPT-'.$index]);
        }
        $other->update(['is_active' => false]);
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        foreach ([PlansIndex::class => 'SCOPE-PLAN-', ReceiptsIndex::class => 'SCOPE-RECEIPT-'] as $class => $code) {
            Livewire::test($class)->assertSee($code.'0')->assertSee($code.'1')->assertDontSee($code.'2')
                ->set('filterSiteId', $other->id)->assertSee($code.'1')->assertDontSee($code.'0')
                ->set('filterSiteId', $outsider->id)->assertForbidden();
        }
        $filtered = Livewire::test(PlansIndex::class)->set('filterSiteId', $other->id)->assertOk();
        $this->actor->sites()->detach($other);
        $filtered->call('$refresh')->assertForbidden();
        Livewire::test(PlansIndex::class)->assertSee('SCOPE-PLAN-0')->assertDontSee('SCOPE-PLAN-1');
        $this->assertSame($this->site->id, session('crm.site_id'));
    }

    public function test_receiving_only_reader_can_list_plans_at_each_assigned_site_without_supplier_profiles(): void
    {
        $other = $this->assignedSite();
        $local = PurchasePlan::factory()->create(['site_id' => $this->site->id]);
        $remote = PurchasePlan::factory()->create(['site_id' => $other->id]);
        $reader = User::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->where('code', 'goods-receipts.create')->pluck('id'));
        $reader->roles()->attach($role);
        $reader->sites()->attach([$this->site->id, $other->id]);
        $this->actingAs($reader)->withSession(['crm.site_id' => $this->site->id]);
        Livewire::test(PlansIndex::class)->assertSee($local->code)->assertSee($remote->code)->assertDontSee($local->supplier->name)
            ->assertViewHas('canCreate', false)->assertViewHas('records', fn (LengthAwarePaginator $rows) => collect($rows->items())
            ->every(fn ($entry) => ! array_key_exists('supplier_id', $entry) && ! array_key_exists('supplier', $entry)));
    }

    public function test_shift_list_filter_is_separate_from_opening_form_and_command_key(): void
    {
        $this->stock();
        $other = $this->assignedSite();
        $historical = Shift::factory()->closed()->create(['site_id' => $other->id, 'business_period_id' => Shift::query()->findOrFail($this->shift)->business_period_id]);
        $other->update(['is_active' => false]);
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $component = Livewire::test(ShiftsIndex::class)->assertViewHas('records', fn (LengthAwarePaginator $rows) => $rows->total() === 2)
            ->call('openForm')->assertSet('form.site_id', $this->site->id)->assertSet('siteId', $this->site->id);
        $key = $component->get('requestKey');
        $component->set('filterSiteId', $other->id)->assertViewHas('records', fn (LengthAwarePaginator $rows) => $rows->modelKeys() === [$historical->id])
            ->assertSet('form.site_id', $this->site->id)->assertSet('siteId', $this->site->id)->assertSet('requestKey', $key)
            ->set('filterSiteId', '')->assertViewHas('records', fn (LengthAwarePaginator $rows) => $rows->total() === 2);
        $this->assertSame($this->site->id, session('crm.site_id'));
        $component->set('filterSiteId', Site::factory()->create()->id)->assertForbidden();
    }

    public function test_api_filter_contract_still_requires_one_explicit_site_for_each_document_family(): void
    {
        foreach ([SaleQuery::class, SaleDocumentQuery::class, PurchasePlanQuery::class, GoodsReceiptQuery::class, TransferQuery::class] as $class) {
            try {
                app($class)->filters([]);
                $this->fail($class.' must keep the API site_id requirement.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('site_id', $error->errors());
            }
        }
    }

    private function assignedSite(): Site
    {
        $site = Site::factory()->create();
        $this->actor->sites()->attach($site);

        return $site;
    }

    private function saleAt(Site $site, string $code): Sale
    {
        $shift = Shift::factory()->closed()->create(['site_id' => $site->id]);

        return Sale::factory()->create(['shift_id' => $shift->id, 'code' => $code]);
    }
}
