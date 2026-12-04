<?php

namespace Tests\Feature\Core\Sales;

use App\Livewire\Sales\Create;
use App\Livewire\Sales\Index;
use App\Livewire\Sales\Show;
use App\Models\Customer;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use Livewire\Livewire;

class UiTest extends SalesTestCase
{
    public function test_office_crm_rejects_checkout_even_with_sales_permission_and_keeps_documents_readable(): void
    {
        $this->stock();
        $this->actingAs($this->actor, 'web');
        $this->get(route('crm.sales.create'))->assertForbidden();
        Livewire::test(Create::class)->assertForbidden();
        Livewire::test(Index::class)->assertViewHas('canCreate', false)->assertDontSee('dusk="sale-create"', false);
        $this->assertDatabaseCount('sales', 0);
        $sale = $this->postSale();
        Livewire::test(Show::class, ['sale' => $sale['document_id']])->assertSee('180.000 đ')->assertSee('SALE-LOT-1')
            ->assertDontSee('dusk="sale-return"', false)->assertDontSee('dusk="sale-void"', false)->assertDontSee('dusk="sale-price-correction"', false);
    }

    public function test_list_local_date_filter_still_retains_validation_without_writing(): void
    {
        $this->actingAs($this->actor, 'web');
        Livewire::test(Index::class)->set('fromAt', '2026-02-30T17:00')->assertSet('fromAt', '2026-02-30T17:00')
            ->assertViewHas('filterError', fn ($error) => $error !== '');
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_sales_read_without_customer_permission_hides_profiles_in_html_and_cannot_open_other_site(): void
    {
        $this->stock();
        $customer = Customer::factory()->create(['name' => 'Khách riêng tư của đơn', 'type' => 'WHOLESALE']);
        $sale = $this->postSale($this->confirmed([...$this->input(), 'sale_kind' => 'WHOLESALE', 'customer_id' => $customer->id]));
        $reader = User::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->where('code', 'sales.view')->pluck('id'));
        $reader->roles()->attach($role);
        $reader->sites()->attach($this->site);
        $this->actingAs($reader, 'web');
        $this->get(route('crm.sales.show', $sale['document_id']))->assertOk()->assertDontSee($customer->id)->assertDontSee($customer->name)->assertSee('180.000 đ');
        $foreign = Sale::factory()->create();
        $this->get(route('crm.sales.show', $foreign->id))->assertForbidden();
    }
}
