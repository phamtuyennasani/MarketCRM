<?php

namespace Tests\Feature\Core\Catalog;

use App\Livewire\Catalog\Customers\Form as CustomerForm;
use App\Livewire\Catalog\Products\Form as ProductForm;
use App\Livewire\Catalog\Products\Index as ProductIndex;
use App\Models\Attachment;
use App\Models\Customer;
use App\Models\Permission;
use App\Models\Product;
use App\Models\RequestResult;
use App\Models\Site;
use App\Models\Supplier;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

class CatalogLivewireTest extends CatalogTestCase
{
    public function test_web02_product_form_creates_real_record_then_edit_deactivates_and_detail_rereads_it(): void
    {
        $actor = $this->actorWith(['catalog.manage']);
        $this->actingAs($actor);
        Livewire::test(ProductForm::class)->set('data.code', 'WEB-P1')->set('data.name', 'Su su trên CRM')->set('data.category', 'Rau củ')->call('save')->assertHasNoErrors();
        $record = Product::sole();
        $this->get('/crm/products/'.$record->id)->assertOk()->assertSee('Su su trên CRM')->assertSee('Rau củ');
        Livewire::test(ProductForm::class, ['id' => $record->id])->set('data.name', 'Su su đã ngừng')->set('data.is_active', false)->call('save')->assertHasNoErrors();
        $this->assertFalse($record->fresh()->is_active);
        Livewire::test(ProductForm::class, ['id' => $record->id])->assertSet('data.is_active', false);
        $this->get('/crm/products/'.$record->id)->assertOk()->assertSee('Su su đã ngừng')->assertSee('Ngừng sử dụng');
    }

    public function test_web02_customer_duplicate_confirmation_keeps_two_independent_profiles(): void
    {
        $site = Site::factory()->create();
        $actor = $this->actorWith(['customers.view', 'customers.create'], [$site]);
        $existing = Customer::factory()->create(['code' => 'KH-OLD', 'name' => 'Khách cũ', 'phone' => '0901234567', 'phone_normalized' => '0901234567']);
        $this->actingAs($actor);
        $form = Livewire::test(CustomerForm::class)->set('data.code', 'KH-WEB')->set('data.name', 'Khách hồ sơ riêng')->set('data.phone', '+84 901 234 567')->call('save')
            ->assertHasErrors(['form'])->assertSet('duplicateWarning', true)->assertSee('Khách cũ');
        $this->assertSame(1, Customer::count());
        $form->call('confirmDuplicateAndSave')->assertHasNoErrors();
        $this->assertSame(2, Customer::where('phone_normalized', '0901234567')->count());
        $this->assertSame('Khách cũ', $existing->fresh()->name);
    }

    public function test_customer_creation_selects_a_local_authorized_site_before_editing(): void
    {
        $a = Site::factory()->create();
        $b = Site::factory()->create();
        $outside = Site::factory()->create();
        $actor = $this->actorWith(['customers.view', 'customers.create'], [$a, $b]);
        $this->actingAs($actor);
        $this->get('/crm/customers')->assertOk()->assertSee('Tạo mới');
        Livewire::test(CustomerForm::class)->assertSee('Chọn sạp cho thao tác này')->assertDontSee('dusk="catalog-save"', false);
        $this->get('/crm/customers/create?site_id='.$outside->id)->assertForbidden();
        Livewire::withQueryParams(['site_id' => $b->id])->test(CustomerForm::class)->assertSet('commandSiteId', $b->id)
            ->set('data.code', 'LOCAL-CUSTOMER')->set('data.name', 'Khách chọn tại phiếu')->call('save')->assertHasNoErrors();
        $this->assertSame($b->id, RequestResult::query()->where('operation', 'catalog.customers.save')->sole()->site_id);
        $this->assertNull(session('crm.site_id'));
    }

    public function test_version_conflict_requires_rereading_before_save_and_preserves_input(): void
    {
        $actor = $this->actorWith(['catalog.manage']);
        $record = Product::factory()->create(['name' => 'Ban đầu']);
        $this->actingAs($actor);
        $form = Livewire::test(ProductForm::class, ['id' => $record->id])->set('data.name', 'Bản người dùng đang nhập');
        $record->update(['name' => 'Bản mới trên máy chủ', 'version' => 2]);
        $form->call('save')->assertHasErrors(['form'])->assertSet('data.name', 'Bản người dùng đang nhập')->assertSee('Bản mới trên máy chủ');
        $this->assertSame('Bản mới trên máy chủ', $record->fresh()->name);
        $form->call('reloadEntry')->assertSet('data.version', 2)->assertSet('data.name', 'Bản mới trên máy chủ')->set('data.name', 'Đã xác nhận lại')->call('save')->assertHasNoErrors();
        $this->assertSame('Đã xác nhận lại', $record->fresh()->name);
        $this->assertSame(3, $record->fresh()->version);
    }

    public function test_staff_cannot_open_edit_route_or_invoke_form_action_and_explicit_wrong_site_cannot_read_catalog(): void
    {
        $site = Site::factory()->create();
        $other = Site::factory()->create();
        $actor = $this->actorWith(['catalog.view', 'stock.market.view'], [$site]);
        $record = Product::factory()->create();
        $supplier = Supplier::factory()->create();
        $this->actingAs($actor);
        $this->get('/crm/products/'.$record->id.'/edit')->assertForbidden();
        Livewire::test(ProductForm::class, ['id' => $record->id])->assertForbidden();
        $this->get('/crm/suppliers/'.$supplier->id)->assertForbidden();
        $this->get('/crm/products/'.$record->id.'?site_id='.$other->id)->assertForbidden();
        $this->get('/crm/products/'.$record->id)->assertOk()->assertSee($record->name);
    }

    public function test_missing_selected_site_reads_shared_catalog_through_current_assigned_permissions(): void
    {
        $site = Site::factory()->create();
        $other = Site::factory()->create();
        $actor = $this->actorWith(['catalog.view'], [$site, $other]);
        $record = Product::factory()->create(['name' => 'PRIVATE CATALOG CONTENT']);
        $this->actingAs($actor);
        $this->get('/crm/products')->assertOk()->assertSee('dusk="catalog-index"', false)->assertSee($record->name);
        $this->get('/crm/products/'.$record->id)->assertOk()->assertSee('dusk="catalog-show"', false)->assertSee($record->name);
    }

    public function test_public_save_action_rechecks_permission_after_the_form_was_already_opened(): void
    {
        $actor = $this->actorWith(['catalog.manage']);
        $record = Product::factory()->create(['name' => 'Không được thay đổi']);
        $this->actingAs($actor);
        $form = Livewire::test(ProductForm::class, ['id' => $record->id])->set('data.name', 'Lệnh gửi trực tiếp sau thu hồi quyền');
        $actor->roles()->first()->permissions()->detach(Permission::where('code', 'catalog.manage')->sole());
        $form->call('save')->assertForbidden();
        $this->assertSame('Không được thay đổi', $record->fresh()->name);
        $this->assertSame(0, RequestResult::count());
    }

    public function test_product_image_upload_from_livewire_persists_private_image_and_product_reference(): void
    {
        Storage::fake('local');
        $actor = $this->actorWith(['catalog.manage']);
        $this->actingAs($actor);
        Livewire::test(ProductForm::class)->set('data.code', 'WEB-IMG')->set('data.name', 'Sản phẩm ảnh thật')->set('photo', UploadedFile::fake()->image('product.png'))
            ->call('save')->assertHasNoErrors();
        $product = Product::sole();
        $attachment = Attachment::sole();
        $this->assertSame($attachment->id, $product->image_attachment_id);
        Storage::disk('local')->assertExists($attachment->path);
        $this->get('/crm/products/'.$product->id)->assertOk()->assertSee('/crm/attachments/'.$attachment->id, false);
    }

    public function test_search_filter_and_empty_state_read_real_records_and_hide_create_for_readonly_staff(): void
    {
        $site = Site::factory()->create();
        $actor = $this->actorWith(['catalog.view'], [$site]);
        Product::factory()->create(['name' => 'Rau tươi', 'category' => 'Rau', 'is_active' => true]);
        Product::factory()->create(['name' => 'Hàng cũ', 'category' => 'Khác', 'is_active' => false]);
        $this->actingAs($actor);
        Livewire::test(ProductIndex::class)->set('search', 'Rau tươi')->assertSee('Rau tươi')->assertDontSee('Hàng cũ')->assertDontSee('Tạo mới')
            ->set('search', 'Không tồn tại')->assertSee('Không có danh mục phù hợp');
    }
}
