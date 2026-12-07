<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Office;

use App\Models\AuditLog;
use App\Models\NotificationEvent;
use App\Models\Permission;
use App\Models\Product;
use App\Models\PurchasePlan;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Site;
use App\Models\Supplier;
use App\Models\User;
use App\Modules\Purchasing\PurchasePlanCommands;
use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use Database\Seeders\PermissionSeeder;
use DateTimeImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\Support\UsesCommittedTransferDatabase;
use Tests\Unit\Shared\FrozenClock;

/** ST009 uses native plan commands and Office cookies; fixtures never create stock or cash entries. */
final class PurchasePlanCreatePageTest extends TestCase
{
    use DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    private const string SAVE = 'purchasing.purchase-plan.save';

    private const string SEND = 'purchasing.purchase-plan.send';

    private User $manager;

    private Site $site;

    private Supplier $supplier;

    private Product $product;

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        Queue::fake();
        $this->withoutVite();
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-02T18:00:00.123456Z')));
        $this->site = Site::factory()->create(['code' => 'ST009-A', 'name' => 'Sạp chưa mở sổ', 'opening_status' => 'NOT_READY']);
        $this->supplier = Supplier::factory()->create(['code' => 'NCC-009', 'name' => 'Nhà cung cấp Cà rốt', 'notes' => 'Không trả ghi chú nội bộ']);
        $this->product = Product::factory()->create(['code' => 'SP-009', 'name' => 'Cà rốt']);
        $this->manager = $this->actor(['purchase-plans.manage', 'purchase-plans.view', 'suppliers.view', 'costs.manage', 'costs.view']);
    }

    public function test_page_and_active_options_follow_native_minimal_grants_without_catalog_or_ready_requirements(): void
    {
        $this->get('/crm/purchase-plans/create')->assertRedirect('/login');
        $this->getJson($this->optionsUrl())->assertUnauthorized();
        $other = Site::factory()->create(['code' => 'ST009-B', 'name' => 'Sạp đang chuẩn bị']);
        $inactive = Site::factory()->create(['code' => 'ST009-C', 'is_active' => false]);
        $inactiveSupplier = Supplier::factory()->create(['is_active' => false]);
        $inactiveProduct = Product::factory()->create(['is_active' => false]);
        foreach (['purchase-plans.view', 'goods-receipts.view', 'goods-receipts.create'] as $read) {
            $actor = $this->actor(['purchase-plans.manage', 'suppliers.view', $read]);
            $this->actingAs($actor, 'web')->get('/crm/purchase-plans/create')->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page->component('Crm/PlanCreate', false)
                    ->where('user.id', $actor->id)->where('initialSiteId', $this->site->id)
                    ->where('initialDate', '2026-12-03')->has('sites', 1)->where('sites.0.id', $this->site->id)->etc());
            $data = $this->getJson($this->optionsUrl())->assertOk()->json();
            $this->assertFalse($data['can_manage_cost']);
            $this->assertSame(['lines' => 200, 'qty_scale' => 3, 'cost_scale' => 4, 'options' => 20000], $data['limits']);
            $this->assertSame([['id' => $this->supplier->id, 'code' => $this->supplier->code, 'name' => $this->supplier->name]], $data['suppliers']);
            $this->assertSame([['id' => $this->product->id, 'code' => $this->product->code, 'name' => $this->product->name]], $data['products']);
            $this->assertFalse(collect($data['suppliers'])->contains('id', $inactiveSupplier->id));
            $this->assertFalse(collect($data['products'])->contains('id', $inactiveProduct->id));
            foreach (['notes', 'phone', 'image_attachment_id', 'optional_expected_cost', 'proposed_sale_price'] as $private) {
                $this->assertArrayNotHasKey($private, $data['suppliers'][0]);
                $this->assertArrayNotHasKey($private, $data['products'][0]);
            }
        }
        $minimal = $this->actor(['purchase-plans.manage', 'suppliers.view', 'purchase-plans.view'], [$this->site, $other, $inactive]);
        $this->actingAs($minimal, 'web')->get('/crm/purchase-plans/create?site_id='.$other->id)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('sites', 2)->where('initialSiteId', $other->id)->etc());
        $this->getJson($this->optionsUrl($other))->assertOk()->assertJsonPath('site.id', $other->id);
        $this->getJson($this->optionsUrl($inactive))->assertForbidden();
        $this->assertSame('NOT_READY', $this->site->fresh()->opening_status);
        $this->assertNoStockOrCash();
    }

    public function test_options_require_each_live_native_grant_assignment_and_identity_and_mask_cost_capability(): void
    {
        foreach ([['purchase-plans.manage'], ['suppliers.view', 'purchase-plans.view'],
            ['purchase-plans.manage', 'purchase-plans.view'], ['purchase-plans.manage', 'suppliers.view']] as $grants) {
            $actor = $this->actor($grants);
            $this->actingAs($actor, 'web')->get('/crm/purchase-plans/create')->assertForbidden();
            $this->getJson($this->optionsUrl())->assertForbidden();
        }
        $actor = $this->actor(['purchase-plans.manage', 'suppliers.view', 'purchase-plans.view']);
        $this->actingAs($actor, 'web');
        $this->getJson('/crm/purchase-plans/create/options')->assertUnprocessable();
        $this->getJson('/crm/purchase-plans/create/options?site_id=bad')->assertUnprocessable();
        $this->getJson('/crm/purchase-plans/create?plan_id='.$this->product->id)->assertUnprocessable();
        $foreign = Site::factory()->create();
        $this->getJson($this->optionsUrl($foreign))->assertForbidden();
        $this->get('/crm/purchase-plans/create?site_id='.$foreign->id)->assertForbidden();
        $this->getJson($this->optionsUrl())->assertOk()->assertJsonPath('can_manage_cost', false);
        $this->create('no-price', $this->input('NO-PRICE'));
        $priced = $this->input('DENIED-ZERO');
        $priced['lines'][0]['optional_expected_cost'] = '0';
        $this->postJson('/api/office/v1/purchase-plans', $priced, ['Idempotency-Key' => 'denied-zero'])->assertForbidden();
        $this->assertDatabaseMissing('request_results', ['request_key' => 'denied-zero']);
        $role = $actor->roles()->sole();
        $role->permissions()->attach(Permission::query()->where('code', 'costs.manage')->value('id'));
        $this->getJson($this->optionsUrl())->assertOk()->assertJsonPath('can_manage_cost', true);
        $inserted = null;
        DB::listen(function (QueryExecuted $event) use (&$inserted): void {
            if ($inserted === null && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `suppliers`')) {
                $inserted = Product::factory()->create(['code' => 'ST009-NEW-DURING-READ']);
            }
        });
        $snapshot = $this->getJson($this->optionsUrl())->assertOk()->json();
        $this->assertInstanceOf(Product::class, $inserted);
        $this->assertFalse(collect($snapshot['products'])->contains('id', $inserted->id));
        $next = $this->getJson($this->optionsUrl())->assertOk()->json();
        $this->assertTrue(collect($next['products'])->contains('id', $inserted->id));
        $revoked = false;
        DB::listen(function (QueryExecuted $event) use ($role, &$revoked): void {
            if (! $revoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `products`')) {
                $revoked = true;
                $role->permissions()->detach(Permission::query()->where('code', 'suppliers.view')->value('id'));
            }
        });
        $this->getJson($this->optionsUrl())->assertForbidden();
        $this->assertTrue($revoked);
        $role->permissions()->attach(Permission::query()->where('code', 'suppliers.view')->value('id'));
        $actor->sites()->detach($this->site);
        $this->getJson($this->optionsUrl())->assertForbidden();
        $actor->sites()->attach($this->site);
        $actor->forceFill(['is_active' => false])->save();
        $this->assertDatabaseHas('users', ['id' => $actor->id, 'is_active' => false]);
        $this->getJson($this->optionsUrl())->assertForbidden();
        $this->assertNoStockOrCash();
    }

    public function test_cookie_create_preserves_three_and_four_decimal_facts_null_zero_and_native_validation(): void
    {
        $this->actingAs($this->manager, 'web');
        $zero = Product::factory()->create();
        $priced = Product::factory()->create();
        $input = $this->input('st009-delivery_01');
        $input['lines'] = [
            ['product_id' => $this->product->id, 'planned_qty' => '1.125'],
            ['product_id' => $zero->id, 'planned_qty' => '2', 'optional_expected_cost' => '0'],
            ['product_id' => $priced->id, 'planned_qty' => '3.001', 'optional_expected_cost' => '14000.0001'],
        ];
        $result = $this->create('decimal-draft', $input);
        $this->assertEqualsCanonicalizing(['document_id', 'status', 'version', 'operation', 'request_key', 'site_id'], array_keys($result));
        $plan = PurchasePlan::query()->findOrFail($result['document_id']);
        $this->assertSame('ST009-DELIVERY_01', $plan->code);
        $this->assertSame('DRAFT', $plan->status);
        $this->assertSame(1, $plan->version);
        $this->assertSame('Giao tại văn phòng quản lý.', $plan->notes);
        $lines = $plan->lines()->orderBy('line_no')->get();
        $this->assertSame(['1.125', '2.000', '3.001'], $lines->pluck('planned_qty')->all());
        $this->assertSame([null, '0.0000', '14000.0001'], $lines->pluck('optional_expected_cost')->all());
        $this->assertSame([null, null, null], $lines->pluck('proposed_sale_price')->all());
        $this->assertSame(['0.000', '0.000', '0.000'], $lines->pluck('received_qty')->all());
        $this->assertTrue($lines->every(fn ($line) => $line->expected_date->format('Y-m-d') === '2026-12-04'));
        $base = $this->input('INVALID-INPUT');
        $invalid = [
            [...$base, 'version' => 1], [...$base, 'code' => ''], [...$base, 'status' => 'SENT'],
            [...$base, 'expected_date' => '2026-02-30'],
            [...$base, 'lines' => [...$base['lines'], ...$base['lines']]],
        ];
        foreach (['0', '1.0001', 1.125] as $qty) {
            $invalid[] = [...$base, 'lines' => [['product_id' => $this->product->id, 'planned_qty' => $qty]]];
        }
        foreach (['1.00001', '-1', 1000] as $cost) {
            $invalid[] = [...$base, 'lines' => [['product_id' => $this->product->id, 'planned_qty' => '1', 'optional_expected_cost' => $cost]]];
        }
        foreach ($invalid as $index => $body) {
            $this->postJson('/api/office/v1/purchase-plans', $body, ['Idempotency-Key' => 'invalid-create-'.$index])->assertUnprocessable();
            $this->assertDatabaseMissing('request_results', ['request_key' => 'invalid-create-'.$index]);
        }
        $this->supplier->update(['is_active' => false]);
        $this->postJson('/api/office/v1/purchase-plans', $base, ['Idempotency-Key' => 'inactive-supplier'])->assertUnprocessable();
        $this->supplier->update(['is_active' => true]);
        $this->product->update(['is_active' => false]);
        $this->postJson('/api/office/v1/purchase-plans', $base, ['Idempotency-Key' => 'inactive-product'])->assertUnprocessable();
        $this->product->update(['is_active' => true]);
        $this->site->update(['is_active' => false]);
        $this->postJson('/api/office/v1/purchase-plans', $base, ['Idempotency-Key' => 'inactive-site'])->assertConflict()
            ->assertJsonPath('code', 'PURCHASE_SITE_INACTIVE');
        $this->assertDatabaseCount('purchase_plans', 1);
        $this->assertDatabaseCount('request_results', 1);
        $this->assertDatabaseCount('notification_events', 0);
        $this->assertNoStockOrCash();
    }

    public function test_create_and_send_are_separate_versioned_idempotent_commands_with_no_stock_side_effects(): void
    {
        $this->actingAs($this->manager, 'web');
        $input = $this->input('ST009-TWO-STEPS');
        $draft = $this->create('two-stage-save', $input);
        $this->assertDatabaseHas('purchase_plans', ['id' => $draft['document_id'], 'status' => 'DRAFT', 'version' => 1]);
        $sendUrl = '/api/office/v1/purchase-plans/'.$draft['document_id'].'/send';
        $this->postJson($sendUrl, ['site_id' => $this->site->id, 'version' => 1])->assertUnprocessable();
        $this->postJson($sendUrl, ['site_id' => $this->site->id, 'version' => 2], ['Idempotency-Key' => 'two-stage-send'])
            ->assertConflict()->assertJsonPath('code', 'PURCHASE_PLAN_VERSION_CONFLICT');
        $this->assertDatabaseMissing('request_results', ['request_key' => 'two-stage-send']);
        $this->assertDatabaseHas('purchase_plans', ['id' => $draft['document_id'], 'status' => 'DRAFT', 'version' => 1]);
        $body = ['site_id' => $this->site->id, 'version' => 1];
        $sent = $this->postJson($sendUrl, $body, ['Idempotency-Key' => 'two-stage-send'])->assertOk()
            ->assertJsonPath('status', 'SENT')->assertJsonPath('version', 2)->assertJsonPath('operation', self::SEND)->json();
        $this->assertNotSame($draft['request_key'], $sent['request_key']);
        $this->assertEquals($sent, $this->postJson($sendUrl, [...$body, 'request_key' => 'two-stage-send'])->assertOk()->json());
        $this->assertEquals($draft, $this->postJson('/api/office/v1/purchase-plans', $input, ['Idempotency-Key' => 'two-stage-save'])->assertOk()->json());
        $this->postJson('/api/office/v1/purchase-plans', [...$input, 'notes' => 'Đã đổi nội dung'], ['Idempotency-Key' => 'two-stage-save'])
            ->assertConflict()->assertJsonPath('code', 'REQUEST_KEY_CONFLICT');
        $this->postJson($sendUrl, [...$body, 'version' => 2], ['Idempotency-Key' => 'two-stage-send'])
            ->assertConflict()->assertJsonPath('code', 'REQUEST_KEY_CONFLICT');
        $this->assertDatabaseCount('purchase_plans', 1);
        $this->assertDatabaseCount('request_results', 2);
        $this->assertSame('purchase-plan.sent', NotificationEvent::query()->sole()->type);
        $this->assertDatabaseHas('purchase_plans', ['id' => $draft['document_id'], 'status' => 'SENT', 'version' => 2]);
        $this->assertNoStockOrCash();
    }

    public function test_office_recovery_returns_original_draft_and_sent_results_after_later_state_and_write_grant_loss(): void
    {
        $this->actingAs($this->manager, 'web');
        $draft = $this->create('original-save', $this->input('ST009-ORIGINAL'));
        $sent = $this->postJson('/api/office/v1/purchase-plans/'.$draft['document_id'].'/send',
            ['site_id' => $this->site->id, 'version' => 1], ['Idempotency-Key' => 'original-send'])->assertOk()->json();
        app(PurchasePlanCommands::class)->cancel($this->manager, $draft['document_id'], 'later-cancel',
            ['site_id' => $this->site->id, 'version' => 2, 'reason' => 'Hủy sau khi đã gửi.']);
        $role = $this->manager->roles()->sole();
        $role->permissions()->sync(Permission::query()->where('code', 'purchase-plans.view')->pluck('id'));
        $before = $this->businessState();
        foreach ([[self::SAVE, 'original-save', $draft], [self::SEND, 'original-send', $sent]] as [$operation, $key, $expected]) {
            $response = $this->getJson($this->resultUrl($operation, $key))->assertOk();
            $this->assertEquals($expected, $response->json());
            foreach (['payload_hash', 'after_data', 'before_data', 'optional_expected_cost', 'lines', 'notes'] as $private) {
                $this->assertArrayNotHasKey($private, $response->json());
            }
        }
        $this->assertSame($before, $this->businessState());
        $this->assertDatabaseHas('purchase_plans', ['id' => $draft['document_id'], 'status' => 'CANCELLED', 'version' => 3]);
        $role->permissions()->detach();
        $this->getJson($this->resultUrl(self::SAVE, 'original-save'))->assertForbidden();
        $this->getJson($this->resultUrl(self::SEND, 'original-send'))->assertForbidden();
        $this->assertNoStockOrCash();
    }

    public function test_owned_site_results_pending_and_completed_recheck_live_permissions_and_account_after_snapshot(): void
    {
        $this->actingAs($this->manager, 'web');
        $this->create('live-save', $this->input('ST009-LIVE'));
        RequestResult::query()->create(['operation' => self::SAVE, 'request_key' => 'live-pending', 'actor_user_id' => $this->manager->id,
            'site_id' => $this->site->id, 'payload_hash' => str_repeat('b', 64)]);
        $this->getJson($this->resultUrl(self::SAVE, 'live-pending'))->assertStatus(202)->assertHeader('Retry-After', '1')
            ->assertJsonPath('code', 'REQUEST_IN_PROGRESS');
        $this->getJson($this->resultUrl(self::SAVE, 'not-recorded'))->assertNotFound()->assertJsonPath('code', 'REQUEST_RESULT_NOT_FOUND');
        $other = $this->actor(['purchase-plans.view']);
        $this->actingAs($other, 'web')->getJson($this->resultUrl(self::SAVE, 'live-save'))->assertNotFound();
        $this->getJson($this->resultUrl(self::SAVE, 'live-pending'))->assertNotFound();
        $this->actingAs($this->manager, 'web');
        $foreign = Site::factory()->create();
        $this->manager->sites()->attach($foreign);
        $this->getJson($this->resultUrl(self::SAVE, 'live-save', $foreign))->assertNotFound();
        $this->getJson($this->resultUrl(self::SAVE, 'live-save').'&actor_user_id='.$other->id)->assertUnprocessable();
        $role = $this->manager->roles()->sole();
        $revoked = false;
        DB::listen(function (QueryExecuted $event) use ($role, &$revoked): void {
            if (! $revoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `request_results`')) {
                $revoked = true;
                $role->permissions()->detach();
            }
        });
        $this->getJson($this->resultUrl(self::SAVE, 'live-pending'))->assertForbidden();
        $this->assertTrue($revoked);
        $role->permissions()->attach(Permission::query()->where('code', 'purchase-plans.view')->value('id'));
        $disabled = false;
        DB::listen(function (QueryExecuted $event) use (&$disabled): void {
            if (! $disabled && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `audit_logs`')) {
                $disabled = true;
                DB::table('users')->where('id', $this->manager->id)->update(['is_active' => false]);
            }
        });
        $this->getJson($this->resultUrl(self::SAVE, 'live-save'))->assertForbidden();
        $this->assertTrue($disabled);
        $this->assertNoStockOrCash();
    }

    public function test_typed_office_recovery_rejects_malformed_claims_audits_and_coherent_wrong_plan_binding(): void
    {
        $this->actingAs($this->manager, 'web');
        $original = $this->create('tamper-save', $this->input('ST009-TAMPER'));
        $second = $this->create('other-save', $this->input('ST009-OTHER'));
        $claim = RequestResult::query()->where('operation', self::SAVE)->where('request_key', 'tamper-save')->sole();
        $native = $claim->result_payload;
        foreach (['scalar-json', 7, [], [...$native, 'version' => 1.5], [...$native, 'version' => '1'],
            [...$native, 'status' => 'SENT'], [...$native, 'private_data' => 'must-not-escape']] as $invalid) {
            $claim->update(['result_payload' => $invalid]);
            $response = $this->getJson($this->resultUrl(self::SAVE, 'tamper-save'))->assertNotFound()
                ->assertJsonPath('code', 'REQUEST_RESULT_NOT_FOUND');
            $this->assertStringNotContainsString('must-not-escape', $response->getContent());
        }
        $claim->update(['result_reference' => $second['document_id'], 'result_payload' => [...$native, 'document_id' => $second['document_id']]]);
        $this->getJson($this->resultUrl(self::SAVE, 'tamper-save'))->assertNotFound();
        $claim->update(['result_reference' => $original['document_id'], 'result_payload' => $native]);
        $audit = AuditLog::query()->where('operation', self::SAVE)->where('request_key', 'tamper-save')
            ->where('action', 'purchasing.purchase-plan.saved')->sole();
        $after = $audit->after_data;
        foreach (['bad-audit', [...$after, 'version' => 1.5], [...$after, 'document_id' => $second['document_id']]] as $invalid) {
            $audit->update(['after_data' => $invalid]);
            $this->getJson($this->resultUrl(self::SAVE, 'tamper-save'))->assertNotFound();
        }
        $audit->update(['after_data' => $after]);
        $completed = AuditLog::query()->where('operation', self::SAVE)->where('request_key', 'tamper-save')->where('action', 'command.completed')->sole();
        $completed->update(['after_data' => ['document_id' => $second['document_id']]]);
        $this->getJson($this->resultUrl(self::SAVE, 'tamper-save'))->assertNotFound();
        $completed->update(['after_data' => ['document_id' => $original['document_id']]]);
        $this->getJson($this->resultUrl(self::SAVE, 'tamper-save'))->assertOk()->assertJsonPath('document_id', $original['document_id']);
        $this->assertNoStockOrCash();
    }

    /** @param list<string> $grants @param list<Site>|null $sites */
    private function actor(array $grants, ?array $sites = null): User
    {
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->whereIn('code', $grants)->pluck('id'));
        $actor = User::factory()->create();
        $actor->roles()->attach($role);
        $actor->sites()->attach(array_map(fn (Site $site) => $site->id, $sites ?? [$this->site]));

        return $actor;
    }

    /** @return array<string,mixed> */
    private function input(string $code): array
    {
        return ['site_id' => $this->site->id, 'supplier_id' => $this->supplier->id, 'code' => $code,
            'expected_date' => '2026-12-04', 'notes' => 'Giao tại văn phòng quản lý.',
            'lines' => [['product_id' => $this->product->id, 'planned_qty' => '1.125']]];
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    private function create(string $key, array $input): array
    {
        return $this->postJson('/api/office/v1/purchase-plans', $input, ['Idempotency-Key' => $key])->assertOk()
            ->assertJsonPath('status', 'DRAFT')->assertJsonPath('version', 1)->assertJsonPath('operation', self::SAVE)
            ->assertJsonPath('site_id', $this->site->id)->assertJsonPath('request_key', $key)->json();
    }

    private function optionsUrl(?Site $site = null): string
    {
        return '/crm/purchase-plans/create/options?site_id='.($site ?? $this->site)->id;
    }

    private function resultUrl(string $operation, string $key, ?Site $site = null): string
    {
        return '/api/office/v1/request-results?'.http_build_query(['operation' => $operation, 'request_key' => $key,
            'site_id' => ($site ?? $this->site)->id]);
    }

    private function assertNoStockOrCash(): void
    {
        foreach (['goods_receipts', 'lots', 'stock_events', 'stock_movements', 'stock_balances', 'cash_events', 'receivable_entries', 'shifts'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    /** @return array<string,string> */
    private function businessState(): array
    {
        $result = [];
        foreach (['purchase_plans', 'purchase_plan_lines', 'request_results', 'audit_logs', 'notification_events', 'stock_events', 'cash_events'] as $table) {
            $rows = DB::table($table)->get()->map(fn ($row) => json_encode((array) $row, JSON_THROW_ON_ERROR))->sort()->values()->all();
            $result[$table] = hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
        }

        return $result;
    }
}
