<?php

namespace Tests\Feature\Core\Inventory;

use App\Livewire\Inventory\LotShow;
use App\Models\Lot;
use App\Models\Permission;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Feature\Core\StockCounts\StockCountTestCase;

class LotReadSitesTest extends StockCountTestCase
{
    public function test_direct_lot_detail_resolves_only_authorized_related_site_ignoring_operating_context_and_redacts_prices(): void
    {
        Queue::fake();
        $this->stock(['8']);
        $b = Site::factory()->create(['code' => 'LOT-READ-B']);
        $private = Site::factory()->create(['code' => 'LOT-PRIVATE-C', 'name' => 'Điểm riêng ngoài quyền của lô C']);
        $this->actor->sites()->attach([$b->id, $private->id]);
        foreach ([[$b, [['lot_id' => $this->lots[0]->id, 'condition' => 'SELLABLE', 'qty' => '3']]],
            [$private, [['lot_code' => 'PRIVATE-LOT-OUTSIDE-ASSIGNMENT', 'product_id' => $this->product->id, 'condition' => 'SELLABLE', 'qty' => '3', 'origin_received_at' => '2026-11-20T01:00:00Z']]]] as [$site, $lines]) {
            $opening = app(SaveOpeningBalance::class)->handle($this->actor, 'lot-read-save-'.$site->id, ['site_id' => $site->id, 'code' => 'LOT-READ-'.$site->code,
                'opening_at' => '2026-12-01T16:00:00Z', 'count_confirmed' => true, 'counted_total_qty' => '3', 'lines' => $lines]);
            app(PostOpeningBalance::class)->handle($this->actor, 'lot-read-post-'.$site->id, ['opening_balance_id' => $opening['document_id'], 'version' => 1]);
        }
        $reader = User::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->attach(Permission::query()->where('code', 'stock.view')->sole()->id);
        $reader->roles()->attach($role);
        $reader->sites()->attach($b);
        $this->actingAs($reader)->withSession(['crm.site_id' => $this->site->id]);
        $claims = RequestResult::query()->count();
        $page = Livewire::test(LotShow::class, ['lot' => $this->lots[0]->id])->assertSet('siteId', $b->id)
            ->assertSee($b->name)->assertSee('3.000')->assertDontSee($private->name)
            ->assertViewHas('entry', fn (array $entry): bool => $entry['site_id'] === $b->id
                && ! array_key_exists('unit_cost', $entry['lot']) && ! array_key_exists('supplier', $entry['lot']));
        $this->get('/crm/lots/'.$this->lots[0]->id)->assertOk()->assertSee($b->name)->assertSee('3.000');
        $this->get('/crm/lots/'.$this->lots[0]->id.'?site_id='.$this->site->id)->assertForbidden();
        $this->get('/crm/lots/'.Lot::query()->where('lot_code', 'PRIVATE-LOT-OUTSIDE-ASSIGNMENT')->sole()->id)->assertForbidden();
        $this->assertSame($claims, RequestResult::query()->count());
        $reader->roles()->detach();
        $page->call('$refresh')->assertForbidden();
    }
}
