<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Office;

use App\Models\AuthDevice;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Reason;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Site;
use App\Models\Supplier;
use App\Models\User;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Reporting\Financial\Data\FinancialReportFilters;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\UsesCommittedTransferDatabase;

class OfficeSpaApiTest extends TestCase
{
    use DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    private Site $siteA;

    private Site $siteB;

    private User $admin;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);

        $this->siteA = Site::factory()->create(['code' => 'SAP-A', 'name' => 'Sạp A']);
        $this->siteB = Site::factory()->create(['code' => 'SAP-B', 'name' => 'Sạp B']);

        $managerRole = Role::query()->where('code', 'manager')->sole();
        $staffRole = Role::query()->where('code', 'staff')->sole();

        $this->admin = User::factory()->create([
            'username' => 'office.admin',
            'email' => 'office.admin@example.com',
            'password' => 'StrongPass123!',
            'is_active' => true,
        ]);
        $this->admin->roles()->attach($managerRole);
        $this->admin->sites()->attach([$this->siteA->id, $this->siteB->id]);

        $this->staff = User::factory()->create([
            'username' => 'stall.staff',
            'email' => 'stall.staff@example.com',
            'password' => 'StaffPass123!',
            'is_active' => true,
        ]);
        $this->staff->roles()->attach($staffRole);
        $this->staff->sites()->attach([$this->siteA->id]);
    }

    public function test_sanctum_spa_cookie_auth_password_rotation_deactivation_and_channel_isolation(): void
    {
        // Unauthenticated Office API request returns 401 JSON (never HTML redirect).
        $this->get('/api/office/v1/auth/me')
            ->assertStatus(401)
            ->assertJsonPath('code', 'UNAUTHENTICATED');

        // CSRF cookie endpoint works for Vue SPA bootstrap.
        $this->get('/sanctum/csrf-cookie')->assertNoContent();

        // Wrong password rejected with 422.
        $this->postJson('/api/office/v1/auth/login', [
            'username' => 'office.admin',
            'password' => 'WrongPassword123',
        ])->assertStatus(422);

        // Login with uppercase/padded username succeeds via web session, creates zero AuthDevices or PATs.
        $login = $this->postJson('/api/office/v1/auth/login', [
            'username' => '  OFFICE.ADMIN  ',
            'password' => 'StrongPass123!',
        ]);
        $login->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('user.id', $this->admin->id)
            ->assertJsonPath('user.username', 'office.admin')
            ->assertJsonPath('user.single_site_required', false);
        $this->assertCount(2, $login->json('sites'));
        $this->assertSame(0, AuthDevice::query()->count());
        $this->assertSame(0, DB::table('personal_access_tokens')->count());

        // /auth/me works with the session cookie.
        $this->getJson('/api/office/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.username', 'office.admin');

        // Web session cookie is strictly rejected on Flutter /api/v1/* routes (requires PAT + AuthDevice).
        $this->getJson('/api/v1/me')->assertStatus(401);
        $this->getJson('/api/v1/sites')->assertStatus(401);

        // POS/field write routes and transfer write routes do NOT exist on /api/office/v1/*.
        $this->assertContains($this->postJson('/api/office/v1/sales', [])->status(), [404, 405]);
        $this->assertContains($this->postJson('/api/office/v1/debt-collections', [])->status(), [404, 405]);
        $this->assertContains($this->postJson('/api/office/v1/shifts/open', [])->status(), [404, 405]);
        $this->assertContains($this->postJson('/api/office/v1/shifts/'.$this->siteA->id.'/close', [])->status(), [404, 405]);
        $this->assertContains($this->postJson('/api/office/v1/cash-sources', [])->status(), [404, 405]);
        $this->assertContains($this->postJson('/api/office/v1/transfers', [])->status(), [404, 405]);
        $this->assertContains($this->postJson('/api/office/v1/waste-documents', [])->status(), [404, 405]);
        $this->assertContains($this->postJson('/api/office/v1/inventory/condition-changes', [])->status(), [404, 405]);

        // The same web session cannot bypass Office restrictions by calling the mobile writers.
        $this->postJson('/api/v1/shifts/'.$this->siteA->id.'/close', [])->assertUnauthorized();
        $this->postJson('/api/v1/cash-sources', [])->assertUnauthorized();

        // Password change updates password, revokes other mobile tokens, keeps current session alive.
        $this->putJson('/api/office/v1/auth/password', [
            'current_password' => 'StrongPass123!',
            'password' => 'BrandNewPass456!',
            'password_confirmation' => 'BrandNewPass456!',
        ])->assertOk()->assertJsonPath('password_updated', true);

        $this->getJson('/api/office/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.id', $this->admin->id);

        // Logout clears session cleanly.
        $this->postJson('/api/office/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('logged_out', true);

        $this->getJson('/api/office/v1/auth/me')->assertStatus(401);

        // Re-login with new password, then deactivate user -> next request returns 403 JSON.
        $this->postJson('/api/office/v1/auth/login', [
            'username' => 'office.admin',
            'password' => 'BrandNewPass456!',
        ])->assertOk();

        $this->admin->forceFill(['is_active' => false])->save();
        $this->getJson('/api/office/v1/auth/me')->assertStatus(403);
    }

    public function test_single_site_staff_cannot_access_admin_office_endpoints(): void
    {
        $this->postJson('/api/office/v1/auth/login', [
            'username' => 'stall.staff',
            'password' => 'StaffPass123!',
        ])->assertOk()->assertJsonPath('user.single_site_required', true);

        $this->getJson('/api/office/v1/users')->assertStatus(403);
        $this->getJson('/api/office/v1/sites')->assertStatus(403);
        $this->postJson('/api/office/v1/goods-receipts/direct', [
            'site_id' => $this->siteA->id,
            'supplier_id' => Supplier::factory()->create()->id,
            'lines' => [[
                'product_id' => Product::factory()->create()->id,
                'accepted_qty' => '5.000',
            ]],
        ], ['Idempotency-Key' => 'staff-direct-receipt-deny'])->assertStatus(403);

        $this->postJson('/api/office/v1/stock-adjustments', [
            'site_id' => $this->siteA->id,
            'reason_text' => 'Nhân viên không được phép điều chỉnh',
            'notes' => 'Kiểm thử từ chối',
            'lines' => [],
        ], ['Idempotency-Key' => 'staff-adj-deny'])->assertStatus(422);
    }

    public function test_office_spa_end_to_end_identity_catalog_inventory_purchasing_and_reports(): void
    {
        $this->postJson('/api/office/v1/auth/login', [
            'username' => 'office.admin',
            'password' => 'StrongPass123!',
        ])->assertOk();

        // 1. Identity: list sites, users, roles, permissions; create staff at 1 site; reassign site and inspect history.
        $this->getJson('/api/office/v1/sites')->assertOk()->assertJsonPath('pagination.total', 2);
        $this->getJson('/api/office/v1/roles')->assertOk()->assertJsonPath('pagination.total', 3);
        $this->getJson('/api/office/v1/permissions')->assertOk()->assertJsonStructure(['data' => [['id', 'code', 'name', 'is_site_scoped']]]);

        $staffRoleId = Role::query()->where('code', 'staff')->sole()->id;

        // Multi-site assignment for staff rejected with 422.
        $this->postJson('/api/office/v1/users', [
            'name' => 'Nhân viên mới',
            'username' => 'nv.moi',
            'email' => 'nv.moi@example.com',
            'password' => 'SecretStaff123!',
            'is_active' => true,
            'role_ids' => [$staffRoleId],
            'site_ids' => [$this->siteA->id, $this->siteB->id],
        ], ['Idempotency-Key' => 'office-user-multi-fail'])->assertStatus(422);

        // Single-site staff creation succeeds.
        $createdStaff = $this->postJson('/api/office/v1/users', [
            'name' => 'Nhân viên mới',
            'username' => 'nv.moi',
            'email' => 'nv.moi@example.com',
            'password' => 'SecretStaff123!',
            'is_active' => true,
            'role_ids' => [$staffRoleId],
            'site_id' => $this->siteA->id,
            'site_change_note' => 'Phân công ban đầu vào Sạp A',
        ], ['Idempotency-Key' => 'office-user-create'])->assertOk();
        $staffId = $createdStaff->json('document_id');

        // Reassign staff from Site A -> Site B with note and verify history via GET /users/{id}.
        $this->putJson('/api/office/v1/users/'.$staffId, [
            'name' => 'Nhân viên mới',
            'username' => 'nv.moi',
            'email' => 'nv.moi@example.com',
            'is_active' => true,
            'role_ids' => [$staffRoleId],
            'site_id' => $this->siteB->id,
            'site_change_note' => 'Chuyển sang phụ trách Sạp B',
            'version' => 1,
        ], ['Idempotency-Key' => 'office-user-reassign'])->assertOk();

        $this->getJson('/api/office/v1/users/'.$staffId)
            ->assertOk()
            ->assertJsonPath('data.site_id', $this->siteB->id)
            ->assertJsonCount(2, 'data.site_assignment_history')
            ->assertJsonPath('data.site_assignment_history.0.note', 'Chuyển sang phụ trách Sạp B');

        // 2. Catalog CRUD + cross-site customer profile.
        $productRes = $this->postJson('/api/office/v1/products', [
            'code' => 'SUSU',
            'name' => 'Su su Đà Lạt',
            'is_active' => true,
        ], ['Idempotency-Key' => 'office-prod-create'])->assertOk();
        $productId = $productRes->json('document_id');

        $supplierRes = $this->postJson('/api/office/v1/suppliers', [
            'code' => 'NCC-DL',
            'name' => 'Nhà vườn Đà Lạt',
            'is_active' => true,
        ], ['Idempotency-Key' => 'office-sup-create'])->assertOk();
        $supplierId = $supplierRes->json('document_id');

        $customerRes = $this->postJson('/api/office/v1/customers', [
            'code' => 'KH-SI-01',
            'name' => 'Chị Mai sỉ chợ đầu mối',
            'type' => 'WHOLESALE',
            'is_active' => true,
        ], ['Idempotency-Key' => 'office-cust-create'])->assertOk();
        $customerId = $customerRes->json('document_id');

        $this->getJson('/api/office/v1/customers/'.$customerId.'/profile')
            ->assertOk()
            ->assertJsonPath('data.customer.code', 'KH-SI-01')
            ->assertJsonPath('data.summary.site_count', 2)
            ->assertJsonPath('data.summary.total_current_debt', '0');

        // 3. Make Site A ready via zero opening balance, then perform Admin Direct Receipt (no POS shift!),
        //    check grouped stock across all sites, update suggested sale price, and post an Admin Stock Adjustment!
        $this->readySite($this->siteA, 'OB-OFFICE-A');
        $this->readySite($this->siteB, 'OB-OFFICE-B');

        $receiptRes = $this->postJson('/api/office/v1/goods-receipts/direct', [
            'site_id' => $this->siteA->id,
            'supplier_id' => $supplierId,
            'delivery_ref' => 'OFFICE-DEL-001',
            'notes' => 'Admin nhập kho trực tiếp không cần ca POS',
            'lines' => [[
                'product_id' => $productId,
                'accepted_qty' => '100.000',
                'condition' => 'SELLABLE',
                'unit_cost' => '12000',
                'suggested_sale_price' => '18000',
            ]],
        ], ['Idempotency-Key' => 'office-direct-rcpt-1'])->assertOk();
        $lotId = $receiptRes->json('lot_ids.0');

        // Second receipt for same product on Site A -> grouped stock shows 1 row with 150.000 kg!
        $this->postJson('/api/office/v1/goods-receipts/direct', [
            'site_id' => $this->siteA->id,
            'supplier_id' => $supplierId,
            'delivery_ref' => 'OFFICE-DEL-002',
            'lines' => [[
                'product_id' => $productId,
                'accepted_qty' => '50.000',
                'condition' => 'SELLABLE',
            ]],
        ], ['Idempotency-Key' => 'office-direct-rcpt-2'])->assertOk();

        $this->getJson('/api/office/v1/inventory/products')
            ->assertOk()
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('data.0.qty', '150.000')
            ->assertJsonPath('summary.qty', '150.000');

        // The Vue adapter must preserve the Office query's SQL grouping and
        // summary while adding names only for rows in the authorized scope.
        $this->get('/crm/inventory')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn (Assert $page) => $page->component('Crm/InventoryStock', false)
                ->where('filters.site_id', '')->where('canViewStock', true));
        $this->getJson('/crm/inventory/data?per_page=1')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('pagination.total', 1)->assertJsonPath('data.0.qty', '150.000')
            ->assertJsonPath('data.0.site.name', 'Sạp A')->assertJsonPath('summary.qty', '150.000');
        $this->getJson('/crm/inventory/data?condition=HOLD')->assertOk()->assertJsonPath('summary.sellable_qty', '0.000');
        $this->getJson('/crm/inventory/data?page=0')->assertUnprocessable();

        // Update lot suggested sale price with versioned history.
        $this->postJson('/api/office/v1/lots/'.$lotId.'/sale-prices', [
            'site_id' => $this->siteA->id,
            'suggested_price' => '21000',
            'expected_version' => 1,
            'reason' => 'Cập nhật giá chợ sáng',
        ], ['Idempotency-Key' => 'office-sale-price-v2'])->assertOk()->assertJsonPath('version', 2);

        $this->getJson('/api/office/v1/lots/'.$lotId.'/sale-prices?site_id='.$this->siteA->id)
            ->assertOk()
            ->assertJsonPath('data.current.suggested_price', '21000.0000')
            ->assertJsonCount(2, 'data.history');

        // Post independent Admin Stock Adjustment (-10 kg) and inspect list + detail + stock report.
        $adjReason = Reason::factory()->create(['type' => 'ADJUSTMENT', 'is_active' => true]);
        $adjustmentBaseline = $this->getJson('/api/office/v1/lots/'.$lotId.'?site_id='.$this->siteA->id)
            ->assertOk()->json('data.balances.0');
        $adjRes = $this->postJson('/api/office/v1/stock-adjustments', [
            'site_id' => $this->siteA->id,
            'reason_id' => $adjReason->id,
            'reason_text' => 'Điều chỉnh chênh lệch cân sau nhập',
            'notes' => 'Đã đối chiếu biên bản cân với quản lý sạp',
            'lines' => [[
                'lot_id' => $lotId,
                'condition' => 'SELLABLE',
                'qty_delta' => '-10.000',
                'expected_qty_before' => $adjustmentBaseline['qty'],
                'expected_balance_version' => $adjustmentBaseline['balance_version'],
            ]],
        ], ['Idempotency-Key' => 'office-stock-adj-1'])->assertOk();
        $adjId = $adjRes->json('document_id');

        $this->getJson('/api/office/v1/stock-adjustments')->assertOk()->assertJsonPath('pagination.total', 1);
        $this->getJson('/api/office/v1/stock-adjustments/'.$adjId)
            ->assertOk()
            ->assertJsonPath('data.lines.0.qty_before', '100.000')
            ->assertJsonPath('data.lines.0.qty_delta', '-10.000')
            ->assertJsonPath('data.lines.0.qty_after', '90.000');

        // Grouped stock now reflects 140.000 kg; stock report separates admin_adjustment_qty = -10.000!
        $this->getJson('/api/office/v1/inventory/products')
            ->assertOk()
            ->assertJsonPath('data.0.qty', '140.000');

        $this->getJson('/api/office/v1/reports/stock')
            ->assertOk()
            ->assertJsonPath('data.summary.flows.admin_adjustment_qty', '-10.000');

        // 4. Multi-site read surfaces & reports return 200 without requiring site_id.
        $this->getJson('/api/office/v1/purchase-plans')->assertOk();
        $this->getJson('/api/office/v1/goods-receipts')->assertOk()->assertJsonPath('pagination.total', 2);
        $this->getJson('/api/office/v1/sales')->assertOk();
        $this->getJson('/api/office/v1/returns')->assertOk();
        $this->getJson('/api/office/v1/return-financial-resolutions')->assertOk();
        $this->getJson('/api/office/v1/refund-obligations')->assertOk();
        $this->getJson('/api/office/v1/customer-accounts')->assertOk();
        $this->getJson('/api/office/v1/payment-receipts')->assertOk();
        $this->getJson('/api/office/v1/transfers')->assertOk();
        $this->getJson('/api/office/v1/reports/dashboard')->assertOk();
        $this->getJson('/api/office/v1/reports/payments/refunds')->assertOk();
        $this->getJson('/api/office/v1/notifications')->assertOk();
        $this->getJson('/api/office/v1/notifications/unread-count')->assertOk();

        // 5. Flutter /api/v1/* read-only endpoints for lot sale prices & Admin stock adjustments + single-site auth metadata.
        $this->getJson('/api/office/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.single_site_required', false)
            ->assertJsonPath('user.assigned_site_id', null);

        $this->postJson('/api/office/v1/auth/logout')->assertOk();
        $this->app['auth']->forgetGuards();

        $staff = User::factory()->create(['username' => 'staff.flutter.read', 'password' => 'StrongPass123!']);
        $staffRole = Role::query()->where('code', 'staff')->firstOrFail();
        $staff->roles()->attach($staffRole->id);
        $staff->sites()->attach($this->siteA->id);

        $mobileLogin = $this->postJson('/api/v1/auth/login', [
            'username' => 'staff.flutter.read',
            'password' => 'StrongPass123!',
            'device_name' => 'Android Stall A',
            'platform' => 'android',
        ])->assertCreated()
            ->assertJsonPath('user.single_site_required', true)
            ->assertJsonPath('user.assigned_site_id', $this->siteA->id);

        $token = $mobileLogin->json('access_token');
        $headers = ['Authorization' => 'Bearer '.$token];
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/v1/me', $headers)
            ->assertOk()
            ->assertJsonPath('data.single_site_required', true)
            ->assertJsonPath('data.assigned_site_id', $this->siteA->id);

        $this->getJson('/api/v1/lots/'.$lotId.'/sale-prices?site_id='.$this->siteA->id, $headers)
            ->assertOk()
            ->assertJsonPath('data.current.suggested_price', '21000.0000')
            ->assertJsonCount(2, 'data.history');

        $this->getJson('/api/v1/stock-adjustments?site_id='.$this->siteA->id, $headers)
            ->assertOk()
            ->assertJsonPath('pagination.total', 1);

        $this->getJson('/api/v1/stock-adjustments/'.$adjId, $headers)
            ->assertOk()
            ->assertJsonPath('data.lines.0.qty_delta', '-10.000');

        // Flutter channel cannot write Admin stock adjustments (no POST route registered).
        $this->postJson('/api/v1/stock-adjustments', ['site_id' => $this->siteA->id], $headers)
            ->assertStatus(405);
    }

    public function test_catalog_detail_and_update_routes_bind_the_record_before_the_catalog_default(): void
    {
        $this->loginOfficeAdmin();

        foreach ([
            'products' => ['unit' => 'kg'],
            'suppliers' => ['contact' => 'Người giao hàng'],
            'customers' => ['type' => 'WHOLESALE'],
            'reasons' => ['type' => 'ADJUSTMENT'],
        ] as $kind => $fields) {
            $input = ['code' => 'BIND-'.strtoupper($kind), 'name' => 'Danh mục '.$kind, 'is_active' => true, ...$fields];
            $created = $this->postJson('/api/office/v1/'.$kind, $input, ['Idempotency-Key' => 'office-bind-'.$kind.'-create'])
                ->assertOk()->assertJsonPath('version', 1);
            $id = $created->json('document_id');
            $path = '/api/office/v1/'.$kind.'/'.$id;

            $this->getJson($path)->assertOk()
                ->assertJsonPath('data.id', $id)
                ->assertJsonPath('data.name', $input['name'])
                ->assertJsonPath('data.version', 1);

            $updated = [...$input, 'name' => 'Đã đổi tên '.$kind, 'version' => 1];
            $this->putJson($path, $updated, ['Idempotency-Key' => 'office-bind-'.$kind.'-update'])
                ->assertOk()->assertJsonPath('document_id', $id)
                ->assertJsonPath('version', 2)->assertJsonPath('entry.name', $updated['name']);

            // Archiving uses the same versioned update route and keeps the record readable.
            $archived = [...$updated, 'is_active' => false, 'version' => 2];
            $this->putJson($path, $archived, ['Idempotency-Key' => 'office-bind-'.$kind.'-archive'])
                ->assertOk()->assertJsonPath('status', 'INACTIVE')->assertJsonPath('version', 3);
            $this->getJson($path)->assertOk()
                ->assertJsonPath('data.id', $id)->assertJsonPath('data.name', $updated['name'])
                ->assertJsonPath('data.is_active', false)->assertJsonPath('data.version', 3);

            $this->putJson($path, $updated, ['Idempotency-Key' => 'office-bind-'.$kind.'-stale'])
                ->assertConflict()->assertJsonPath('code', 'CATALOG_VERSION_CONFLICT');
        }
    }

    public function test_product_image_urls_follow_the_current_channel_on_upload_read_and_cross_channel_replay(): void
    {
        Storage::fake('local');
        $this->loginOfficeAdmin();
        $file = UploadedFile::fake()->image('product.png', 12, 12);
        $key = 'office-product-image-url';
        $uploaded = $this->post('/api/office/v1/attachments', ['image' => $file], [
            'Accept' => 'application/json', 'Idempotency-Key' => $key,
        ])->assertOk();
        $id = $uploaded->json('attachment_id');
        $officeUrl = $uploaded->json('url');
        $this->assertSame('/api/office/v1/attachments/'.$id, parse_url($officeUrl, PHP_URL_PATH));
        $this->get($officeUrl)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $product = Product::factory()->create(['image_attachment_id' => $id]);
        foreach (['/api/office/v1/products', '/api/office/v1/products/'.$product->id] as $path) {
            $response = $this->getJson($path)->assertOk();
            $this->assertSame($officeUrl, $response->json(str_ends_with($path, $product->id) ? 'data.image_url' : 'data.0.image_url'));
        }
        $claim = RequestResult::query()->where('operation', 'catalog.product-image.store')->where('request_key', $key)->sole();
        $immutable = $claim->result_payload;
        $this->assertSame('/api/v1/attachments/'.$id, parse_url($immutable['url'], PHP_URL_PATH));
        $this->postJson('/api/office/v1/auth/logout')->assertOk();

        $headers = $this->mobileAdminHeaders();
        $mobile = $this->post('/api/v1/attachments', ['image' => $file], $headers + ['Idempotency-Key' => $key])->assertOk();
        $this->assertSame($immutable['url'], $mobile->json('url'));
        $this->get($mobile->json('url'), $headers)->assertOk();
        $secondFile = UploadedFile::fake()->image('mobile-product.png', 13, 13);
        $second = $this->post('/api/v1/attachments', ['image' => $secondFile], $headers + ['Idempotency-Key' => 'mobile-product-image-url'])->assertOk();
        $secondClaim = RequestResult::query()->where('operation', 'catalog.product-image.store')->where('request_key', 'mobile-product-image-url')->sole();
        $secondImmutable = $secondClaim->result_payload;

        $this->loginOfficeAdmin();
        $this->post('/api/office/v1/attachments', ['image' => $file], ['Accept' => 'application/json', 'Idempotency-Key' => $key])
            ->assertOk()->assertJsonPath('url', $officeUrl);
        $replayed = $this->post('/api/office/v1/attachments', ['image' => $secondFile], [
            'Accept' => 'application/json', 'Idempotency-Key' => 'mobile-product-image-url',
        ])->assertOk()->assertJsonPath('attachment_id', $second->json('attachment_id'));
        $this->assertStringContainsString('/api/office/v1/attachments/', $replayed->json('url'));
        $this->get($replayed->json('url'))->assertOk();
        $this->getJson($immutable['url'])->assertUnauthorized();
        $this->assertSame($immutable, $claim->fresh()->result_payload);
        $this->assertSame($secondImmutable, $secondClaim->fresh()->result_payload);
    }

    public function test_office_recovery_presents_all_stall_image_urls_for_cookie_access_without_weakening_image_policies(): void
    {
        Storage::fake('local');
        $headers = $this->mobileAdminHeaders();
        $uploads = [];
        foreach ([
            'receipt-images' => 'purchasing.receipt-image.store',
            'sale-return-images' => 'sales.sale-return-image.store',
            'stock-count-images' => 'inventory.stock-count-image.store',
            'waste-images' => 'inventory.waste-image.store',
            'stock-condition-images' => 'inventory.stock-condition-image.store',
        ] as $segment => $operation) {
            $key = 'office-url-'.$segment;
            $result = $this->post('/api/v1/'.$segment, [
                'site_id' => $this->siteA->id, 'image' => UploadedFile::fake()->image($segment.'.png', 10, 10),
            ], $headers + ['Idempotency-Key' => $key])->assertOk();
            $claim = RequestResult::query()->where('operation', $operation)->where('request_key', $key)->sole();
            $uploads[] = [$segment, $operation, $key, $result->json('attachment_id'), $claim, $claim->result_payload];
        }
        $this->loginOfficeAdmin();
        foreach ($uploads as [$segment, $operation, $key, $id, $claim, $immutable]) {
            $lookup = '/api/office/v1/request-results?'.http_build_query(['operation' => $operation, 'request_key' => $key, 'site_id' => $this->siteA->id]);
            $result = $this->getJson($lookup)->assertOk();
            $this->assertSame('/api/office/v1/'.$segment.'/'.$id, parse_url($result->json('url'), PHP_URL_PATH));
            $this->get($result->json('url'))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->getJson($immutable['url'])->assertUnauthorized();
            $this->assertSame($immutable, $claim->fresh()->result_payload);
        }
        $this->postJson('/api/office/v1/auth/logout')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/office/v1/auth/login', ['username' => 'stall.staff', 'password' => 'StaffPass123!'])->assertOk();
        foreach ($uploads as [$segment, $operation, $key, $id]) {
            // An unbound upload remains private to its owner even at the same site.
            $this->getJson('/api/office/v1/'.$segment.'/'.$id)->assertForbidden();
        }
    }

    public function test_office_csv_download_urls_support_cookie_access_recovery_and_mobile_replay_without_mutating_claims(): void
    {
        $this->readySite($this->siteA, 'OB-OFFICE-URLS');
        $this->loginOfficeAdmin();
        $stockInput = ['site_ids' => [$this->siteA->id], 'include_costs' => false];
        $stock = $this->postJson('/api/office/v1/reports/stock/exports', $stockInput, ['Idempotency-Key' => 'office-url-stock-export'])->assertOk();
        $financial = $this->getJson('/api/office/v1/reports/payments/refunds?'.http_build_query(['site_ids' => [$this->siteA->id]]))->assertOk()->json('data');
        $financialInput = [...app(FinancialReportFilters::class)->requestValues($financial['filters']), 'expected_source_fingerprint' => $financial['source_fingerprint']];
        $refunds = $this->postJson('/api/office/v1/reports/payments/refunds/exports', $financialInput, ['Idempotency-Key' => 'office-url-refund-export'])->assertOk();
        $exports = [
            ['reports.export.create', 'office-url-stock-export', '/reports/stock/exports', $stockInput, $stock],
            ['financial-reports.export.create', 'office-url-refund-export', '/reports/payments/refunds/exports', $financialInput, $refunds],
        ];
        $snapshots = [];
        foreach ($exports as [$operation, $key, $path, $input, $response]) {
            $url = $response->json('data.download_url');
            $this->assertStringStartsWith('/api/office/v1/', $url);
            $this->get($url)->assertOk()->assertHeader('X-Content-SHA256', $response->json('data.sha256'));
            $claim = RequestResult::query()->where('operation', $operation)->where('request_key', $key)->sole();
            $snapshots[$key] = [$claim, $claim->result_payload];
            $lookup = $this->getJson('/api/office/v1/request-results?'.http_build_query(['operation' => $operation, 'request_key' => $key, 'site_id' => $this->siteA->id]))->assertOk();
            $this->assertSame($url, $lookup->json('download_url'));
            $this->getJson($claim->result_payload['download_url'])->assertUnauthorized();
        }
        $this->postJson('/api/office/v1/auth/logout')->assertOk();
        $headers = $this->mobileAdminHeaders();
        foreach ($exports as [$operation, $key, $path, $input]) {
            $response = $this->postJson('/api/v1'.$path, $input, $headers + ['Idempotency-Key' => $key])->assertOk();
            $this->assertStringStartsWith('/api/v1/', $response->json('data.download_url'));
            $this->get($response->json('data.download_url'), $headers)->assertOk();
            [$claim, $immutable] = $snapshots[$key];
            $this->assertSame($immutable, $claim->fresh()->result_payload);
        }
    }

    public function test_vue_inventory_lookups_and_data_enforce_current_scope(): void
    {
        $this->withoutVite();
        $this->get('/crm/inventory')->assertRedirect('/login');
        $this->getJson('/crm/inventory/data')->assertUnauthorized();
        $this->actingAs($this->admin, 'web');
        $this->getJson('/crm/inventory/sites?search=SAP-B')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->siteB->id);
        $this->getJson('/crm/inventory/sites?search=no-match')->assertOk()->assertJsonCount(0, 'data');
        $this->get('/crm/inventory?site_id='.$this->siteB->id)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Crm/InventoryStock', false)
                ->where('selectedSite.name', 'Sạp B')->where('filters.site_id', $this->siteB->id));
        $this->admin->sites()->detach($this->siteB);
        $this->getJson('/crm/inventory/sites')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/crm/inventory/data?site_id='.$this->siteB->id)->assertForbidden();
        $this->get('/crm/inventory?site_id='.$this->siteB->id)->assertForbidden();
        $this->admin->roles()->detach();
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->where('canViewStock', false));
        $this->getJson('/crm/inventory/data')->assertForbidden();
        $this->getJson('/crm/inventory/sites')->assertForbidden();
    }

    public function test_vue_management_pages_and_lookups_require_current_server_permissions(): void
    {
        $this->withoutVite();
        $this->get('/crm/sites')->assertRedirect('/login');
        $this->actingAs($this->admin, 'web');
        foreach (['sites', 'users', 'roles', 'products', 'suppliers', 'customers', 'reasons'] as $screen) {
            $this->get('/crm/'.$screen)->assertOk()->assertInertia(fn (Assert $page) => $page->component('Crm/Resource', false)->where('screen', $screen));
            $this->get('/crm/'.$screen.'/create')->assertOk();
        }
        $this->getJson('/crm/lookups/sites?search=SAP-A')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/crm/lookups/permissions?search=identity.manage')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/crm/capabilities')->assertOk()->assertJsonFragment(['identity.manage']);
        $this->get('/crm/does-not-exist')->assertNotFound();
        $this->actingAs($this->staff, 'web');
        $this->get('/crm/sites')->assertForbidden();
        $this->get('/crm/users/create')->assertForbidden();
        $this->getJson('/crm/lookups/permissions')->assertForbidden();
        $this->getJson('/crm/lookups/sites')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->siteA->id);
        $response = $this->getJson('/crm/capabilities?site_id='.$this->siteB->id)->assertOk();
        $this->assertNotContains('stock.view', $response->json('data'));
    }

    private function loginOfficeAdmin(): void
    {
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/office/v1/auth/login', ['username' => 'office.admin', 'password' => 'StrongPass123!'])->assertOk();
    }

    /** @return array<string, string> */
    private function mobileAdminHeaders(): array
    {
        $this->app['auth']->forgetGuards();
        $login = $this->postJson('/api/v1/auth/login', [
            'username' => 'office.admin', 'password' => 'StrongPass123!', 'device_name' => 'URL regression', 'platform' => 'android',
        ])->assertCreated();

        return ['Accept' => 'application/json', 'Authorization' => 'Bearer '.$login->json('access_token')];
    }

    private function readySite(Site $site, string $code): void
    {
        $saved = app(SaveOpeningBalance::class)->handle($this->admin, 'ready-save-'.$code, [
            'site_id' => $site->id,
            'code' => $code,
            'opening_at' => '2026-12-01T00:00:00Z',
            'counted_total_qty' => '0',
            'count_confirmed' => true,
            'notes' => 'Khởi tạo sẵn sàng cho test Office API',
            'lines' => [],
        ]);
        app(PostOpeningBalance::class)->handle($this->admin, 'ready-post-'.$code, [
            'opening_balance_id' => $saved['document_id'],
            'version' => 1,
        ]);
    }
}
