<?php

namespace Tests\Feature\Core\Sales;

use App\Livewire\Sales\Create;
use App\Livewire\Sales\Index;
use App\Livewire\Sales\Show;
use App\Models\Customer;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use App\Modules\Catalog\PhoneNumber;
use App\Modules\Sales\Actions\PostSale;
use App\Support\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Support\Facades\Event;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use RuntimeException;
use Tests\Unit\Shared\FrozenClock;

class UiTest extends SalesTestCase
{
    public function test_cart_preview_and_explicit_confirmation_sell_eight_and_four_as_one_read_only_document(): void
    {
        $this->stock();
        $component = $this->openCart()->assertSee('Chỉ kho')->call('viewAllocation')->assertHasNoErrors()->assertSee('SALE-LOT-1')->assertSee('SALE-LOT-2')
            ->assertSet('preview.total_amount', '180000')->assertSet('preview.groups.0.items.0.qty', '8.000')->assertSet('preview.groups.0.items.1.qty', '4.000');
        $this->assertDatabaseCount('sales', 0);
        $this->assertSame('38.000', StockBalance::query()->sum('qty'));
        $component->call('postSale')->assertHasNoErrors()->assertRedirect();
        $sale = Sale::query()->sole();
        $this->assertSame('180000', $sale->total_amount);
        $this->assertSame('26.000', StockBalance::query()->sum('qty'));
        $this->assertDatabaseCount('sale_items', 2);
        Livewire::test(Show::class, ['sale' => $sale->id])->assertSee('180.000 đ')->assertSee('SALE-LOT-1')->assertSee('SALE-LOT-2')->assertSee('Giải thích làm tròn')
            ->assertDontSee('Xác nhận xuất bán')->assertDontSee('Giá vốn');
    }

    public function test_kg_validation_and_editing_preview_keep_draft_without_reserving_stock(): void
    {
        $this->stock();
        $component = $this->openCart()->set('form.groups.0.total_qty', '0')->call('viewAllocation')->assertHasErrors('form.groups.0.total_qty')
            ->assertSet('form.groups.0.total_qty', '0')->assertSet('preview', []);
        $component->set('form.groups.0.total_qty', '12')->call('viewAllocation')->assertHasNoErrors()->assertSet('preview.total_amount', '180000');
        $component->set('form.groups.0.unit_price', '16000')->assertSet('preview', [])->assertSet('confirmedInput', []);
        $this->assertDatabaseCount('sales', 0);
        $this->assertSame('38.000', StockBalance::query()->sum('qty'));
    }

    public function test_repeated_product_with_two_prices_stays_two_groups_and_uses_shared_fifo_stock(): void
    {
        $this->stock();
        $component = $this->openCart()->set('form.groups.0.total_qty', '1')->set('form.groups.0.unit_price', '100')->call('addGroup')
            ->set('form.groups.1.product_id', $this->product->id)->set('form.groups.1.total_qty', '2')->set('form.groups.1.unit_price', '200')->call('viewAllocation')
            ->assertHasNoErrors()->assertSet('preview.total_qty', '3.000')->assertSet('preview.total_amount', '500');
        $component->call('postSale')->assertHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('sale_groups', 2);
        $this->assertSame('500', Sale::query()->sole()->total_amount);
        $this->assertSame('35.000', StockBalance::query()->sum('qty'));
    }

    public function test_decimal_rounding_preview_and_detail_keep_server_group_total_equal_to_lot_lines(): void
    {
        $this->stock(['1.015', '2.015']);
        $this->openCart()->set('form.groups.0.total_qty', '3.030')->set('form.groups.0.unit_price', '12500')->call('viewAllocation')
            ->assertSet('preview.total_amount', '37875')->assertSet('preview.groups.0.items.0.line_amount', '12688')->assertSet('preview.groups.0.items.1.line_amount', '25187')
            ->call('postSale')->assertHasNoErrors()->assertRedirect();
        $sale = Sale::query()->sole();
        $this->assertSame('37875', $sale->groups()->sum('confirmed_amount'));
        $this->assertSame('37875', $sale->items()->sum('line_amount'));
        Livewire::test(Show::class, ['sale' => $sale->id])->assertSee('37.875 đ')->assertSee('12.688 đ')->assertSee('25.187 đ');
    }

    public function test_stock_changed_keeps_cart_and_key_then_requires_explicit_new_preview_before_posting(): void
    {
        $this->stock();
        $component = $this->openCart()->call('viewAllocation');
        $key = $component->get('requestKey');
        $this->postSale($this->confirmed($this->input('1')), 'competing-sale');
        $component->call('postSale')->assertSet('pending', false)->assertSet('needsReview', true)->assertDispatched('crm-command-resolved')
            ->assertSet('requestKey', $key)->assertSet('form.groups.0.total_qty', '12')->assertSee('Xem lại phân bổ mới');
        $this->assertDatabaseCount('sales', 1);
        $component->call('viewAllocation')->assertSet('needsReview', false)->assertSet('preview.groups.0.items.0.qty', '7.000')->assertSet('preview.groups.0.items.1.qty', '5.000');
        $this->assertNotSame($key, $component->get('requestKey'));
        $this->assertDatabaseCount('sales', 1);
        $component->call('postSale')->assertHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('sales', 2);
        $this->assertSame('25.000', StockBalance::query()->sum('qty'));
    }

    public function test_expired_preview_never_posts_until_the_operator_explicitly_requests_another_allocation(): void
    {
        $this->stock();
        $component = $this->openCart()->call('viewAllocation');
        $key = $component->get('requestKey');
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-02T10:06:00.123456Z')));
        $component->call('postSale')->assertSet('pending', false)->assertSet('needsReview', true)->assertSet('requestKey', $key)->assertSee('hết hạn');
        $this->assertDatabaseCount('sales', 0);
        $component->call('viewAllocation')->assertSet('needsReview', false)->call('postSale')->assertHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('sales', 1);
    }

    public function test_unknown_failure_and_missing_lookup_preserve_exact_cart_payload_and_key_for_retry(): void
    {
        $this->stock();
        $component = $this->openCart()->call('viewAllocation');
        $key = $component->get('requestKey');
        $input = $component->get('confirmedInput');
        $event = 'eloquent.created: '.StockMovement::class;
        Event::listen($event, fn () => throw new RuntimeException('Injected unknown sale outcome.'));
        try {
            $component->call('postSale')->assertSet('pending', true)->assertSet('requestKey', $key)->assertSet('confirmedInput', $input)->assertNotDispatched('crm-command-resolved');
        } finally {
            Event::forget($event);
        }
        $this->assertDatabaseCount('sales', 0);
        $component->call('lookupResult')->assertSet('pending', true)->assertSet('requestKey', $key)->assertSet('confirmedInput', $input)->assertSee('Chưa tìm thấy kết quả đơn bán');
        $component->call('postSale')->assertHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('sales', 1);
        $this->assertSame('26.000', StockBalance::query()->sum('qty'));
    }

    public function test_lost_committed_response_can_be_looked_up_after_shift_close_expiry_and_write_permission_revoke(): void
    {
        $this->stock();
        $component = $this->openCart()->call('viewAllocation');
        $sale = app(PostSale::class)->handle($this->actor, $component->get('requestKey'), $component->get('confirmedInput'));
        $this->actor->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'sales.create')->sole());
        Shift::query()->findOrFail($this->shift)->update(['status' => 'CLOSED', 'closed_by' => $this->actor->id,
            'closed_at' => app(Clock::class)->now()->modify('+1 hour')->format('Y-m-d H:i:s.u')]);
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-02T11:00:00.123456Z')));
        $component->call('lookupResult')->assertRedirect(route('crm.sales.show', $sale['document_id']));
        $this->assertDatabaseCount('sales', 1);
        $this->assertSame('26.000', StockBalance::query()->sum('qty'));
    }

    public function test_pending_cart_cannot_repreview_or_rotate_key_before_outcome_is_known(): void
    {
        $this->stock();
        $this->openCart()->call('viewAllocation')->call('lookupResult')->assertSet('pending', true)->call('viewAllocation')->assertStatus(409);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_inline_customer_duplicate_confirmation_preserves_cart_and_selects_only_one_new_profile(): void
    {
        $this->stock();
        Customer::factory()->create(['name' => 'Khách có cùng số', 'phone' => '0901234567', 'phone_normalized' => PhoneNumber::normalize('0901234567')]);
        $component = $this->openCart()->set('form.sale_kind', 'WHOLESALE')->call('openCustomerForm')->call('saveCustomer')->assertHasErrors('customerForm.name')
            ->assertSet('customerPending', false)->assertDispatched('crm-customer-resolved');
        $component->set('customerForm.name', 'Khách mới đã xác minh')->set('customerForm.phone', '0901234567')->call('saveCustomer')
            ->assertSet('customerPending', false)->assertSee('Khách có cùng số')->assertSet('form.groups.0.total_qty', '12');
        $this->assertDatabaseCount('customers', 1);
        $component->call('confirmDuplicateCustomer')->assertHasNoErrors()->assertSet('customerFormOpen', false)->assertSet('form.groups.0.total_qty', '12')
            ->call('viewAllocation')->assertHasNoErrors()->call('postSale')->assertHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('customers', 2);
        $customer = Customer::query()->where('name', 'Khách mới đã xác minh')->sole();
        $this->assertSame($customer->id, Sale::query()->sole()->customer_id);
        $this->assertSame('WHOLESALE', Sale::query()->sole()->sale_kind);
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

    public function test_selection_and_local_date_filter_errors_preserve_form_and_never_create_a_sale(): void
    {
        $this->stock();
        $this->actingAs($this->actor, 'web');
        Livewire::test(Create::class)->assertSet('siteId', $this->site->id)->assertSee('Xem phân bổ FIFO');
        $second = Site::factory()->create();
        $this->actor->sites()->attach($second);
        Livewire::test(Index::class)->assertViewHas('canCreate', true);
        Livewire::test(Create::class)->assertSee('Chọn sạp cho thao tác này')->assertDontSee('Xem phân bổ FIFO');
        $this->get(route('crm.sales.create', ['site_id' => $this->site->id]))->assertOk()->assertSee('data-crm-dirty="true"', false)->assertSee('wire:confirm=', false);
        $this->get(route('crm.sales.create', ['site_id' => Site::factory()->create()->id]))->assertForbidden();
        $this->get(route('crm.sales.create', ['site_id' => 'invalid-site']))->assertUnprocessable();
        Livewire::test(Index::class)->set('fromAt', '2026-02-30T17:00')->assertSet('fromAt', '2026-02-30T17:00')->assertViewHas('filterError', fn ($error) => $error !== '');
        $this->assertDatabaseCount('sales', 0);
    }

    private function openCart(): Testable
    {
        $this->actingAs($this->actor, 'web');

        return Livewire::test(Create::class)->set('form.groups.0.product_id', $this->product->id)->set('form.groups.0.total_qty', '12')->set('form.groups.0.unit_price', '15000');
    }
}
