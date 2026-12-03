<?php

namespace Tests\Feature\Core\Catalog;

use App\Livewire\Catalog\Customers\Index as CustomerIndex;
use App\Livewire\Catalog\Products\Form as ProductForm;
use App\Livewire\Catalog\Products\Index as ProductIndex;
use App\Livewire\Catalog\Products\Show as ProductShow;
use App\Models\Attachment;
use App\Models\Customer;
use App\Models\Permission;
use App\Models\Product;
use App\Models\RequestResult;
use App\Models\Site;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

class CatalogReadSitesTest extends CatalogTestCase
{
    public function test_scoped_catalog_reader_can_load_private_product_image_without_operating_site_session(): void
    {
        Storage::fake('local');
        $this->actingAs($this->actorWith(['catalog.manage']));
        Livewire::test(ProductForm::class)->set('data.code', 'MARKET-READ-IMAGE')->set('data.name', 'Ảnh sản phẩm theo quyền đọc')
            ->set('photo', UploadedFile::fake()->image('authorized-read.png'))->call('save')->assertHasNoErrors();
        $product = Product::query()->sole();
        $attachment = Attachment::query()->sole();
        $a = Site::factory()->create();
        $b = Site::factory()->create();
        $this->actingAs($this->actorWith(['catalog.view'], [$a, $b]));
        $this->get('/crm/products/'.$product->id.'?site_id='.$b->id)->assertOk()
            ->assertSee(route('crm.attachments.show', ['attachment' => $attachment->id, 'site_id' => $b->id]), false);
        $this->get(route('crm.attachments.show', ['attachment' => $attachment->id, 'site_id' => $b->id]))->assertOk();
        $this->assertNull(session('crm.site_id'));
    }

    public function test_list_and_detail_use_current_authorized_sites_without_operating_context_and_preserve_explicit_filter(): void
    {
        $a = Site::factory()->create();
        $b = Site::factory()->create(['is_active' => false]);
        $private = Site::factory()->create(['name' => 'Điểm riêng ngoài quyền C']);
        $actor = $this->actorWith(['catalog.view'], [$a, $b]);
        $product = Product::factory()->create();
        $this->actingAs($actor);
        Livewire::test(ProductIndex::class)->assertSee($product->name)->assertSet('siteFilter', '')
            ->assertDontSee($private->name)->set('siteFilter', $b->id)->assertSee($product->name);
        Livewire::withQueryParams(['site_id' => strtoupper($b->id)])->test(ProductShow::class, ['id' => $product->id])
            ->assertSet('siteFilter', $b->id)->assertSee($product->name);
        $this->withSession(['crm.site_id' => $a->id])->get('/crm/products?site_id='.$b->id)->assertOk()->assertSee($product->name);
        $this->assertSame($a->id, session('crm.site_id'));
        $this->get('/crm/products/'.$product->id.'?site_id='.$private->id)->assertForbidden();
        $this->assertSame(0, RequestResult::query()->count());
    }

    public function test_default_read_rechecks_grants_and_does_not_turn_a_read_witness_into_customer_write_context(): void
    {
        $a = Site::factory()->create();
        $b = Site::factory()->create();
        $actor = $this->actorWith(['customers.view', 'customers.create'], [$a, $b]);
        $customer = Customer::factory()->create();
        $this->actingAs($actor);
        $component = Livewire::test(CustomerIndex::class)->assertSee($customer->name)->assertDontSee('Tạo mới')
            ->set('siteFilter', $b->id)->assertSee($customer->name)->assertDontSee('Tạo mới');
        $this->assertNull(session('crm.site_id'));
        $actor->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'customers.view')->sole()->id);
        $component->call('$refresh')->assertForbidden();
        $this->assertSame(0, RequestResult::query()->count());
    }
}
