<?php

namespace Tests\Feature\Core\Catalog;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Permission;
use App\Models\Product;
use App\Models\RequestResult;
use App\Models\Site;
use App\Modules\Catalog\CatalogKind;
use App\Modules\Catalog\SaveCatalogEntry;
use App\Support\Errors\DomainError;
use App\Support\Errors\RequestKeyConflict;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class CatalogActionTest extends CatalogTestCase
{
    public function test_create_edit_deactivate_and_replay_preserve_original_result_and_history(): void
    {
        $actor = $this->actorWith(['catalog.manage']);
        $save = app(SaveCatalogEntry::class);
        $input = ['code' => 'rau-01', 'name' => 'Su su loại 1', 'category' => 'Rau củ'];
        $created = $save->handle($actor, CatalogKind::Products, $input, 'product-create');
        $updated = $save->handle($actor, CatalogKind::Products, ['code' => 'RAU-01', 'name' => 'Su su loại 1 đã ngừng', 'unit' => 'kg', 'version' => 1, 'is_active' => false], 'product-deactivate', $created['document_id']);
        $this->assertSame(2, $updated['version']);
        $this->assertSame('INACTIVE', $updated['status']);
        $this->assertSame('RAU-01', Product::sole()->code);
        $this->assertFalse(Product::sole()->is_active);
        $this->assertEquals($created, $save->handle($actor, CatalogKind::Products, $input, 'product-create'));
        $this->assertSame(1, Product::count());
        $this->assertSame(2, RequestResult::count());
        $this->assertSame(2, AuditLog::where('action', 'catalog.products.saved')->count());
        $this->assertSame('Su su loại 1', AuditLog::where('request_key', 'product-deactivate')->where('action', 'catalog.products.saved')->sole()->before_data['name']);
    }

    public function test_changed_payload_and_stale_version_do_not_overwrite_committed_catalog(): void
    {
        $actor = $this->actorWith(['catalog.manage']);
        $save = app(SaveCatalogEntry::class);
        $created = $save->handle($actor, CatalogKind::Products, ['code' => 'P1', 'name' => 'Đã ghi'], 'same-key');
        try {
            $save->handle($actor, CatalogKind::Products, ['code' => 'P2', 'name' => 'Nội dung khác'], 'same-key');
            $this->fail('A request key cannot change its payload.');
        } catch (RequestKeyConflict $exception) {
            $this->assertSame('REQUEST_KEY_CONFLICT', $exception->errorCode);
        }
        try {
            $save->handle($actor, CatalogKind::Products, ['code' => 'P1', 'name' => 'Không được ghi', 'version' => 99], 'stale-version', $created['document_id']);
            $this->fail('A stale version must require rereading.');
        } catch (DomainError $exception) {
            $this->assertSame('CATALOG_VERSION_CONFLICT', $exception->errorCode);
            $this->assertSame('Đã ghi', $exception->details['current']['name']);
        }
        $this->assertSame('Đã ghi', Product::sole()->name);
        $this->assertSame(1, RequestResult::count());
    }

    public function test_duplicate_code_is_field_error_and_never_creates_an_extra_request_or_audit(): void
    {
        $actor = $this->actorWith(['catalog.manage']);
        $save = app(SaveCatalogEntry::class);
        $save->handle($actor, CatalogKind::Products, ['code' => 'P1', 'name' => 'Gốc'], 'first');
        try {
            $save->handle($actor, CatalogKind::Products, ['code' => 'p1', 'name' => 'Trùng mã'], 'duplicate');
            $this->fail('Duplicate codes must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('code', $exception->errors());
        }
        $this->assertSame(1, Product::count());
        $this->assertSame(1, RequestResult::count());
        $this->assertSame(1, AuditLog::where('action', 'catalog.products.saved')->count());
    }

    public function test_exception_after_business_insert_rolls_back_catalog_request_and_audit(): void
    {
        $actor = $this->actorWith(['catalog.manage']);
        $event = 'eloquent.created: '.Product::class;
        Event::listen($event, fn () => throw new RuntimeException('Injected failure after insert.'));
        try {
            app(SaveCatalogEntry::class)->handle($actor, CatalogKind::Products, ['code' => 'ROLLBACK', 'name' => 'Không được giữ'], 'rollback');
            $this->fail('Injected failure must escape the transaction.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Injected failure after insert.', $exception->getMessage());
        } finally {
            Event::forget($event);
        }
        $this->assertSame(0, Product::count());
        $this->assertSame(0, RequestResult::count());
        $this->assertSame(0, AuditLog::count());
    }

    public function test_replay_rechecks_current_assignment_and_permission_before_returning_customer(): void
    {
        $site = Site::factory()->create();
        $actor = $this->actorWith(['customers.create'], [$site]);
        $input = ['code' => 'KH1', 'name' => 'Khách chung'];
        app(SaveCatalogEntry::class)->handle($actor, CatalogKind::Customers, $input, 'customer-once', siteId: $site->id);
        $actor->sites()->detach();
        try {
            app(SaveCatalogEntry::class)->handle($actor, CatalogKind::Customers, $input, 'customer-once', siteId: $site->id);
            $this->fail('Revoked assignment must also deny replay.');
        } catch (AuthorizationException) {
            $this->assertSame(1, Customer::count());
            $this->assertSame(1, RequestResult::count());
        }
    }

    public function test_customer_replay_requires_current_read_permission_but_not_the_revoked_create_permission(): void
    {
        $site = Site::factory()->create();
        $actor = $this->actorWith(['customers.view', 'customers.create'], [$site]);
        $input = ['code' => 'KH-REPLAY', 'name' => 'Đã tạo thành công'];
        $save = app(SaveCatalogEntry::class);
        $result = $save->handle($actor, CatalogKind::Customers, $input, 'readable-replay', siteId: $site->id);
        $actor->roles()->first()->permissions()->detach(Permission::where('code', 'customers.create')->sole());
        $this->assertEquals($result, $save->handle($actor, CatalogKind::Customers, $input, 'readable-replay', siteId: $site->id));
        $this->assertSame(1, Customer::count());
        $this->assertSame(1, RequestResult::count());
        $this->expectException(AuthorizationException::class);
        $save->handle($actor, CatalogKind::Customers, ['code' => 'KH-NEW', 'name' => 'Không được tạo nữa'], 'new-disallowed', siteId: $site->id);
    }

    public function test_global_catalog_replay_uses_current_assigned_read_scope_after_manage_is_revoked(): void
    {
        $site = Site::factory()->create();
        $actor = $this->actorWith(['catalog.manage', 'catalog.view'], [$site]);
        $input = ['code' => 'GLOBAL-REPLAY', 'name' => 'Danh mục chung'];
        $save = app(SaveCatalogEntry::class);
        $result = $save->handle($actor, CatalogKind::Products, $input, 'global-read-replay');
        $actor->roles()->first()->permissions()->detach(Permission::where('code', 'catalog.manage')->sole());
        $this->assertEquals($result, $save->handle($actor, CatalogKind::Products, $input, 'global-read-replay'));
        $actor->sites()->detach();
        $this->expectException(AuthorizationException::class);
        $save->handle($actor, CatalogKind::Products, $input, 'global-read-replay');
    }

    public function test_catalog_model_cannot_be_deleted_and_inactive_customers_cannot_be_created_by_staff_at_inactive_site(): void
    {
        $record = Product::factory()->create();
        try {
            $record->delete();
            $this->fail('Catalog must preserve source references.');
        } catch (DomainError $exception) {
            $this->assertSame('CATALOG_DELETE_FORBIDDEN', $exception->errorCode);
        }
        $this->assertNotNull($record->fresh());
        $site = Site::factory()->create(['is_active' => false]);
        $actor = $this->actorWith(['customers.create'], [$site]);
        $this->expectException(AuthorizationException::class);
        app(SaveCatalogEntry::class)->handle($actor, CatalogKind::Customers, ['code' => 'NO', 'name' => 'Không được tạo'], 'inactive-site', siteId: $site->id);
    }
}
