<?php

namespace Tests\Feature\Core\Transfers;

use App\Livewire\Transfers\Discrepancies\Index as DiscrepanciesIndex;
use App\Livewire\Transfers\Index;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Site;
use App\Models\Transfer;
use App\Models\TransferDiscrepancy;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Livewire;

class ListScopeTest extends TransferTestCase
{
    public function test_default_scope_deduplicates_both_endpoints_and_directions_use_all_authorized_sites(): void
    {
        $this->transferStock();
        $both = $this->createTransfer();
        $outsider = Site::factory()->create();
        $outgoing = Transfer::factory()->create(['source_site_id' => $this->site->id, 'destination_site_id' => $outsider->id]);
        $incoming = Transfer::factory()->create(['source_site_id' => $outsider->id, 'destination_site_id' => $this->destination->id]);
        $hidden = Transfer::factory()->create();
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);

        $component = Livewire::test(Index::class)->assertSee($both->code)->assertSee($outgoing->code)->assertSee($incoming->code)->assertDontSee($hidden->code)
            ->assertViewHas('records', fn (LengthAwarePaginator $rows) => $rows->total() === 3 && count(array_unique(array_column($rows->items(), 'id'))) === 3);
        $component->set('direction', 'OUTGOING')->assertSee($both->code)->assertSee($outgoing->code)->assertDontSee($incoming->code)
            ->set('direction', 'INCOMING')->assertSee($both->code)->assertSee($incoming->code)->assertDontSee($outgoing->code)
            ->set('filterSiteId', $this->site->id)->assertViewHas('records', fn (LengthAwarePaginator $rows) => $rows->total() === 0)
            ->set('direction', 'ALL')->assertSee($both->code)->assertSee($outgoing->code)->assertDontSee($incoming->code)
            ->set('filterSiteId', $outsider->id)->assertForbidden();
        $this->assertSame($this->site->id, session('crm.site_id'));
    }

    public function test_destination_only_reader_sees_inactive_transfer_history_and_discrepancy_without_source_assignment(): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $input = $this->receiptInput($transfer, '20');
        $input['lines'][0]['declared_qty'] = '21';
        $input['lines'][0]['observed_location'] = 'SCOPE-EXCESS-WEIGH';
        $input['lines'][0]['reason'] = 'Đối chiếu lượng thừa riêng';
        $this->receiveTransfer($transfer, $input);
        $discrepancy = TransferDiscrepancy::query()->sole();
        $hidden = Transfer::factory()->create();
        $reader = User::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->where('code', 'transfers.view')->pluck('id'));
        $reader->roles()->attach($role);
        $reader->sites()->attach($this->destination);
        $this->destination->update(['is_active' => false]);
        // A stale unrelated command context must not hide authorized destination reads.
        $this->actingAs($reader)->withSession(['crm.site_id' => $this->site->id]);
        Livewire::test(Index::class)->assertSee($transfer->code)->assertDontSee($hidden->code)->assertViewHas('canCreate', false)
            ->set('filterSiteId', $this->destination->id)->assertSee($transfer->code)->assertSee('Ngừng hoạt động');
        Livewire::test(DiscrepanciesIndex::class)->assertSee($transfer->code)->assertViewHas('records', fn (LengthAwarePaginator $rows) => array_column($rows->items(), 'id') === [$discrepancy->id])
            ->set('filterSiteId', $this->destination->id)->assertSee($transfer->code)
            ->set('filterSiteId', $this->site->id)->assertForbidden();
        $this->assertSame($this->site->id, session('crm.site_id'));
    }
}
