<?php

namespace Tests\Feature\Core\Catalog;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Reason;
use App\Models\RequestResult;
use App\Models\Site;
use App\Models\Supplier;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;

class CatalogApiTest extends CatalogTestCase
{
    #[DataProvider('catalogs')]
    public function test_ac29_shared_catalog_lookup_requires_permission_and_current_site_assignment(string $path, string $model, string $permission): void
    {
        $siteA = Site::factory()->create();
        $siteB = Site::factory()->create();
        $actor = $this->actorWith([$permission, 'stock.market.view'], [$siteA]);
        $record = $model::factory()->create();
        $this->authenticateApiDevice($actor);
        $this->getJson('/api/v1/'.$path.'?site_id='.$siteA->id)->assertOk()->assertJsonPath('data.0.id', $record->id);
        $this->getJson('/api/v1/'.$path.'/'.$record->id.'?site_id='.$siteA->id)->assertOk()->assertJsonPath('data.id', $record->id);
        $this->getJson('/api/v1/'.$path.'?site_id='.$siteB->id)->assertForbidden();
        $this->getJson('/api/v1/'.$path.'/'.$record->id.'?site_id='.$siteB->id)->assertForbidden();
        $this->getJson('/api/v1/'.$path)->assertForbidden();
        $this->deleteJson('/api/v1/'.$path.'/'.$record->id)->assertStatus(405);
        $this->assertNotNull($record->fresh());
    }

    public static function catalogs(): array
    {
        return [
            'products' => ['products', Product::class, 'catalog.view'],
            'suppliers' => ['suppliers', Supplier::class, 'suppliers.view'],
            'customers' => ['customers', Customer::class, 'customers.view'],
            'reasons' => ['reasons', Reason::class, 'catalog.view'],
        ];
    }

    public function test_global_manage_permission_is_explicit_and_readonly_staff_cannot_write(): void
    {
        $site = Site::factory()->create();
        $actor = $this->actorWith(['catalog.view'], [$site]);
        $actor->roles()->first()->update(['code' => 'MANAGER']);
        $this->authenticateApiDevice($actor);
        $this->postJson('/api/v1/products', ['request_key' => 'forbidden', 'site_id' => $site->id, 'code' => 'P1', 'name' => 'Không được tạo'])->assertForbidden();
        $this->getJson('/api/v1/suppliers?site_id='.$site->id)->assertForbidden();
        $this->getJson('/api/v1/customers?site_id='.$site->id)->assertForbidden();
        $this->assertSame(0, Product::count());
    }

    public function test_customer_duplicate_phone_requires_explicit_confirmation_and_does_not_merge_records(): void
    {
        $site = Site::factory()->create();
        $actor = $this->actorWith(['customers.view', 'customers.create'], [$site]);
        $first = Customer::factory()->create(['code' => 'KH-OLD', 'name' => 'Khách gốc', 'phone' => '0901 234 567', 'phone_normalized' => '0901234567']);
        $this->authenticateApiDevice($actor);
        $input = ['request_key' => 'new-customer', 'site_id' => $site->id, 'code' => 'KH-NEW', 'name' => 'Hồ sơ riêng', 'phone' => '+84 901 234 567', 'type' => 'WHOLESALE'];
        $this->postJson('/api/v1/customers', $input)->assertConflict()->assertJsonPath('code', 'CUSTOMER_PHONE_DUPLICATE')
            ->assertJsonPath('details.duplicates.0.id', $first->id);
        $this->assertSame(1, Customer::count());
        $this->assertSame(0, RequestResult::count());
        $this->postJson('/api/v1/customers', [...$input, 'confirm_duplicate_phone' => true])->assertOk()->assertJsonPath('entry.name', 'Hồ sơ riêng');
        $this->assertSame(2, Customer::where('phone_normalized', '0901234567')->count());
        $this->assertSame('Khách gốc', $first->fresh()->name);
        $this->putJson('/api/v1/customers/'.$first->id, ['request_key' => 'forbidden-edit', 'site_id' => $site->id, 'code' => 'KH-OLD', 'name' => 'Không được sửa', 'version' => 1])->assertForbidden();
    }

    public function test_create_permission_alone_does_not_expose_other_customer_personal_data_in_warning(): void
    {
        $site = Site::factory()->create();
        $actor = $this->actorWith(['customers.create'], [$site]);
        $first = Customer::factory()->create(['name' => 'Private existing customer', 'phone' => '0901234567', 'phone_normalized' => '0901234567']);
        $this->authenticateApiDevice($actor);
        $input = ['request_key' => 'create-only', 'site_id' => $site->id, 'code' => 'KH2', 'name' => 'Khách mới', 'phone' => '0901234567'];
        $this->postJson('/api/v1/customers', $input)->assertConflict()->assertJsonMissingPath('details.duplicates')
            ->assertDontSee($first->name)->assertDontSee($first->id);
        $this->postJson('/api/v1/customers', [...$input, 'confirm_duplicate_phone' => true])->assertOk();
        $this->getJson('/api/v1/customers?site_id='.$site->id)->assertForbidden();
    }

    public function test_ac30_resource_allowlist_excludes_future_cost_attributes_from_list_and_detail(): void
    {
        $site = Site::factory()->create();
        $actor = $this->actorWith(['catalog.view'], [$site]);
        $record = Product::factory()->create();
        $event = 'eloquent.retrieved: '.Product::class;
        Event::listen($event, function (Product $product): void {
            $product->setAttribute('purchase_price', 'private-cost-price');
            $product->setAttribute('gross_margin', 'private-margin');
        });
        $this->authenticateApiDevice($actor);
        try {
            foreach (['/api/v1/products?site_id='.$site->id, '/api/v1/products/'.$record->id.'?site_id='.$site->id] as $url) {
                $this->getJson($url)->assertOk()->assertDontSee('purchase_price')->assertDontSee('gross_margin')->assertDontSee('private-cost-price')->assertDontSee('private-margin');
            }
        } finally {
            Event::forget($event);
        }
    }

    public function test_list_filters_and_pagination_use_actual_authorized_context(): void
    {
        $actor = $this->actorWith(['catalog.manage']);
        Product::factory()->count(3)->create(['category' => 'Rau xanh', 'is_active' => true]);
        Product::factory()->create(['category' => 'Khác', 'is_active' => false]);
        $this->authenticateApiDevice($actor);
        $this->getJson('/api/v1/products?category=Rau%20xanh&active=1&page=2&per_page=2')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('pagination', ['page' => 2, 'per_page' => 2, 'total' => 3, 'last_page' => 2])
            ->assertJsonPath('filters.category', 'Rau xanh')->assertJsonPath('filters.site_id', null)
            ->assertJsonPath('permissions.manage', true)->assertJsonPath('complete', true);
        $this->getJson('/api/v1/products?per_page=101')->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR');
    }

    public function test_api_rejects_unsupported_price_field_wrong_unit_and_invalid_reason_type(): void
    {
        $this->authenticateApiDevice($this->actorWith(['catalog.manage']));
        foreach ([['purchase_price' => '100'], ['unit' => 'box']] as $bad) {
            $this->postJson('/api/v1/products', ['request_key' => 'invalid', 'code' => 'P1', 'name' => 'Sai dữ liệu', ...$bad])->assertUnprocessable();
        }
        $this->postJson('/api/v1/reasons', ['request_key' => 'reason-invalid', 'code' => 'R1', 'name' => 'Sai loại', 'type' => 'ANY'])->assertUnprocessable();
        $this->assertSame(0, Product::count());
        $this->assertSame(0, Reason::count());
        $this->assertSame(0, RequestResult::count());
    }
}
