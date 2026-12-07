<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Office;

use App\Models\AdminStockAdjustment;
use App\Models\AuditLog;
use App\Models\Lot;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Reason;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\User;
use App\Modules\Inventory\Actions\BeginStockCount;
use App\Modules\Inventory\Actions\PostAdminStockAdjustment;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\Actions\OpenShift;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Core\Sales\SalesTestCase;
use Tests\Support\AuthenticatesApiDevice;

/** ST012 exercises native management commands in the guarded committed test sandbox. */
final class StockAdjustmentCreatePageTest extends SalesTestCase
{
    use AuthenticatesApiDevice;

    private const OPERATION = 'inventory.admin-adjustment.post';

    private Reason $reason;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->withoutVite();
        $this->site->forceFill(['code' => 'ST12-A', 'name' => 'Sạp Cà rốt Khu A'])->save();
        $this->product->forceFill(['code' => 'ST12-P', 'name' => 'Cà rốt'])->save();
        $this->reason = Reason::factory()->create(['type' => 'ADJUSTMENT', 'code' => 'ST12-COUNT', 'name' => 'Đối chiếu cân thực tế', 'is_active' => true]);
    }

    public function test_page_admission_preserves_native_minimal_permissions_and_exposes_blocked_sites_without_writing(): void
    {
        $lots = $this->opening();
        $notReady = Site::factory()->create(['code' => 'ST12-B', 'name' => 'Sạp chưa khởi tạo']);
        $counting = Site::factory()->create(['code' => 'ST12-C', 'name' => 'Sạp đang kiểm kê']);
        $inactive = Site::factory()->create(['code' => 'ST12-D', 'is_active' => false]);
        $this->actor->sites()->attach([$notReady->id, $counting->id, $inactive->id]);
        $this->opening([], $counting);
        $this->beginCount($counting);
        $this->get('/crm/stock-adjustments/create')->assertRedirect('/login');
        $this->getJson($this->optionsUrl())->assertUnauthorized();
        $minimal = $this->reader(['inventory.adjust', 'stock.view'], [$this->site, $notReady, $counting, $inactive]);
        $this->actingAs($minimal, 'web');
        $before = $this->businessState();
        $query = http_build_query(['site_id' => $this->site->id, 'product_id' => $this->product->id, 'condition' => 'HOLD', 'lot_id' => $lots[0]->id]);
        $this->get('/crm/stock-adjustments/create?'.$query)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Crm/StockAdjustment')->has('sites', 3)->where('initialSiteId', $this->site->id)
            ->where('initialProductId', $this->product->id)->where('initialLotId', $lots[0]->id)->where('initialCondition', 'HOLD')
            ->where('stockAdjustmentCreateUrl', '/crm/stock-adjustments/create'));
        $this->getJson($this->optionsUrl($notReady))->assertOk()->assertJsonPath('can_post', false)->assertJsonPath('block_code', 'NOT_READY');
        $this->getJson($this->optionsUrl($counting))->assertOk()->assertJsonPath('can_post', false)->assertJsonPath('block_code', 'COUNTING');
        $this->getJson($this->optionsUrl())->assertOk()->assertJsonPath('can_post', true)
            ->assertJsonPath('conditions', ['SELLABLE', 'HOLD'])->assertJsonPath('limits.lines', 200)->assertJsonPath('limits.qty_scale', 3)
            ->assertJsonMissingPath('products')->assertJsonMissingPath('unit_cost');
        $this->get('/crm/stock-adjustments/create?site_id='.$inactive->id)->assertForbidden();
        $this->get('/crm/stock-adjustments/create?lot_id='.$lots[0]->id)->assertRedirect()->assertSessionHasErrors('product_id');
        $this->get('/crm/stock-adjustments/create?site_id='.$this->site->id.'&product_id='.$this->product->id.'&lot_id='.fake()->uuid())->assertNotFound();
        $this->assertSame($before, $this->businessState());
        $this->actingAs($this->reader(['stock.view']), 'web');
        $this->get('/crm/inventory')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('stockAdjustmentCreateUrl', null));
        $this->get('/crm/stock-adjustments/create')->assertRedirect('/crm/stock-adjustments');
        $staff = $this->reader(['inventory.adjust', 'stock.view']);
        $staff->roles()->attach(Role::query()->where('code', 'staff')->sole());
        $this->actingAs($staff, 'web')->get('/crm/stock-adjustments/create')->assertRedirect('/crm/stock-adjustments');
    }

    public function test_paged_product_and_reason_lookups_are_literal_site_related_and_do_not_require_catalog_rights(): void
    {
        $extra = [];
        foreach (range(1, 22) as $i) {
            $extra[] = Product::factory()->create(['code' => 'ST12-X'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                'name' => match ($i) {
                    1 => '100% Cải', 2 => 'Cải_đỏ', 3 => 'CảiXđỏ', default => 'Hàng '.$i
                }]);
        }
        $this->opening($extra);
        $extra[0]->forceFill(['is_active' => false])->save();
        $unrelated = Product::factory()->create(['name' => 'Chưa từng có tại sạp']);
        $other = Site::factory()->create();
        Reason::factory()->create(['type' => 'WASTE', 'name' => 'Sai nhóm lý do']);
        Reason::factory()->create(['type' => 'ADJUSTMENT', 'is_active' => false, 'name' => 'Lý do ngừng dùng']);
        $literalReason = Reason::factory()->create(['type' => 'ADJUSTMENT', 'is_active' => true, 'name' => 'Cân_% thực tế']);
        $this->actingAs($this->reader(['inventory.adjust', 'stock.view']), 'web');
        $before = $this->businessState();
        $this->getJson($this->lookupUrl('products'))->assertOk()->assertJsonCount(20, 'data')->assertJsonPath('pagination.total', 23)->assertJsonPath('pagination.per_page', 20);
        $this->getJson($this->lookupUrl('products', ['page' => 2]))->assertOk()->assertJsonCount(3, 'data');
        foreach ([['%', $extra[0]->id], ['_', $extra[1]->id], ['Cà rốt', $this->product->id]] as [$search, $id]) {
            $this->getJson($this->lookupUrl('products', ['search' => $search]))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);
        }
        $this->getJson($this->lookupUrl('reasons', ['search' => '_%']))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $literalReason->id);
        $this->getJson($this->lookupUrl('reasons'))->assertOk()->assertJsonPath('pagination.total', 2);
        $this->getJson($this->optionsUrl().'&product_id='.$extra[0]->id)->assertOk()->assertJsonPath('selected_product.id', $extra[0]->id);
        $this->getJson($this->optionsUrl().'&product_id='.$unrelated->id)->assertNotFound();
        $this->getJson($this->lookupUrl('products', ['site_id' => $other->id]))->assertForbidden();
        foreach ([['per_page' => 21], ['page' => 0], ['condition' => 'HOLD']] as $invalid) {
            $this->getJson($this->lookupUrl('products', $invalid))->assertUnprocessable();
        }
        $this->assertSame($before, $this->businessState());
    }

    public function test_snapshot_proves_condition_specific_zero_and_existing_versions_and_fails_closed_on_cache_drift(): void
    {
        $lots = $this->opening();
        $this->actingAs($this->reader(['inventory.adjust', 'stock.view']), 'web');
        $before = $this->businessState();
        $sell = $this->snapshot();
        $this->assertSame('15.125', $sell['total_qty_before']);
        $this->assertCount(2, $sell['lots']);
        $this->assertSame($lots[0]->id, $sell['lots'][0]['id']);
        $this->assertSame('10.125', $sell['lots'][0]['qty_before']);
        $this->assertTrue($sell['lots'][0]['balance_exists']);
        $this->assertGreaterThan(0, $sell['lots'][0]['balance_version']);
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $sell['source_fingerprint']);
        $hold = $this->snapshot('HOLD');
        $this->assertSame('2.875', $hold['total_qty_before']);
        $byId = collect($hold['lots'])->keyBy('id');
        $this->assertSame('0.000', $byId[$lots[1]->id]['qty_before']);
        $this->assertSame(0, $byId[$lots[1]->id]['balance_version']);
        $this->assertFalse($byId[$lots[1]->id]['balance_exists']);
        foreach (['unit_cost', 'supplier', 'image_url', 'reason_text'] as $private) {
            $this->assertStringNotContainsString('"'.$private.'"', json_encode($hold, JSON_THROW_ON_ERROR));
        }
        $this->assertSame($before, $this->businessState());
        $this->getJson($this->snapshotUrl('TRANSIT'))->assertUnprocessable();
        $this->getJson($this->snapshotUrl().'&as_of=2026-12-01')->assertUnprocessable();
        $balance = $this->balance($lots[0]);
        DB::table('stock_balances')->where('id', $balance->id)->update(['qty' => '10.126']);
        $this->getJson($this->snapshotUrl())->assertConflict()->assertJsonPath('code', 'STOCK_ADJUSTMENT_SOURCE_INCONSISTENT');
        DB::table('stock_balances')->where('id', $balance->id)->update(['qty' => $balance->qty]);
        $this->getJson($this->snapshotUrl())->assertOk()->assertJsonPath('total_qty_before', '15.125');
        $holdBalance = $this->balance($lots[0], 'HOLD');
        DB::table('stock_balances')->where('id', $holdBalance->id)->delete();
        $this->getJson($this->snapshotUrl('HOLD'))->assertConflict()->assertJsonPath('code', 'STOCK_ADJUSTMENT_SOURCE_INCONSISTENT');
    }

    public function test_native_cookie_post_records_exact_per_lot_deltas_once_without_shift_or_financial_side_effects(): void
    {
        $lots = $this->opening();
        $this->actingAs($this->reader(['inventory.adjust', 'stock.view']), 'web');
        $body = $this->body($lots[0], '-1.125');
        $body['code'] = 'st12-post';
        $body['lines'][] = ['lot_id' => $lots[1]->id, 'condition' => 'HOLD', 'qty_delta' => '0.125',
            'expected_qty_before' => '0.000', 'expected_balance_version' => 0, 'source_basis' => 'Biên bản đếm lại đúng lô tại sạp'];
        $posted = $this->createAdjustment($body, 'st012-post');
        $this->assertEqualsCanonicalizing(['document_id', 'code', 'site_id', 'status', 'version', 'reference_adjustment_id',
            'stock_event_id', 'posted_by', 'posted_at', 'lines', 'operation', 'request_key'], array_keys($posted));
        $this->assertSame('ST12-POST', $posted['code']);
        $this->assertSame('POSTED', $posted['status']);
        $this->assertSame(1, $posted['version']);
        $this->assertSame(['10.125', '0.000'], array_column($posted['lines'], 'qty_before'));
        $this->assertSame(['-1.125', '0.125'], array_column($posted['lines'], 'qty_delta'));
        $this->assertSame(['9.000', '0.125'], array_column($posted['lines'], 'qty_after'));
        $this->assertSame('9.000', $this->balance($lots[0])->qty);
        $this->assertSame('0.125', $this->balance($lots[1], 'HOLD')->qty);
        $this->assertDatabaseHas('stock_events', ['id' => $posted['stock_event_id'], 'type' => 'ADMIN_STOCK_ADJUSTMENT']);
        $this->assertSame(2, DB::table('stock_movements')->where('event_id', $posted['stock_event_id'])->count());
        $this->assertSame(1, RequestResult::query()->where('operation', self::OPERATION)->count());
        foreach (['shifts', 'business_periods', 'cash_sessions', 'cash_events', 'receivable_entries', 'sales', 'transfers'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $after = $this->businessState();
        $this->postJson('/api/office/v1/stock-adjustments', $body, ['Idempotency-Key' => 'st012-post'])->assertOk()->assertExactJson($posted);
        $this->postJson('/api/office/v1/stock-adjustments', [...$body, 'request_key' => 'st012-post'])->assertOk()->assertExactJson($posted);
        $mismatch = $body;
        $mismatch['notes'] = 'Nội dung khác không được dùng chung khóa.';
        $this->postJson('/api/office/v1/stock-adjustments', $mismatch, ['Idempotency-Key' => 'st012-post'])->assertConflict();
        $this->assertSame($after, $this->businessState());
    }

    public function test_native_validation_stale_baselines_and_admin_guards_leave_all_allocations_unposted(): void
    {
        $lots = $this->opening();
        $this->actingAs($this->actor, 'web');
        $body = $this->body($lots[0]);
        $invalid = [];
        foreach (['reason_text', 'notes'] as $field) {
            $copy = $body;
            unset($copy[$field]);
            $invalid[] = $copy;
        }
        foreach (['expected_qty_before', 'expected_balance_version'] as $field) {
            $copy = $body;
            $copy['lines'][0][$field] = null;
            $invalid[] = $copy;
        }
        foreach ([['qty_delta' => '0'], ['qty_delta' => '0.0001'], ['qty_delta' => -1], ['qty_delta' => '1'], ['target_qty' => '1']] as $line) {
            $copy = $body;
            $copy['lines'][0] = [...$copy['lines'][0], ...$line];
            $invalid[] = $copy;
        }
        $copy = $body;
        $copy['lines'][] = $copy['lines'][0];
        $invalid[] = $copy;
        foreach ([['type' => 'WASTE'], ['type' => 'ADJUSTMENT', 'is_active' => false]] as $attributes) {
            $invalid[] = [...$body, 'reason_id' => Reason::factory()->create($attributes)->id];
        }
        $before = $this->businessState();
        foreach ($invalid as $i => $payload) {
            $this->postJson('/api/office/v1/stock-adjustments', $payload, ['Idempotency-Key' => 'st012-invalid-'.$i])->assertUnprocessable();
        }
        $negative = $body;
        $negative['lines'][0]['qty_delta'] = '-100';
        $this->postJson('/api/office/v1/stock-adjustments', $negative, ['Idempotency-Key' => 'st012-negative'])->assertConflict()->assertJsonPath('code', 'STOCK_INSUFFICIENT');
        $this->assertSame($before, $this->businessState());
        $this->nativeAdjustment($lots[0], '1.000', 'st012-concurrent');
        $current = $this->balance($lots[0]);
        $afterConcurrent = $this->businessState();
        $this->postJson('/api/office/v1/stock-adjustments', $body, ['Idempotency-Key' => 'st012-stale-qty'])->assertConflict()->assertJsonPath('code', 'STOCK_BALANCE_CHANGED');
        $staleVersion = $body;
        $staleVersion['lines'][0]['expected_qty_before'] = $current->qty;
        $this->postJson('/api/office/v1/stock-adjustments', $staleVersion, ['Idempotency-Key' => 'st012-stale-version'])->assertConflict()->assertJsonPath('code', 'STOCK_BALANCE_VERSION_CONFLICT');
        $multi = $this->body($lots[1]);
        $multi['lines'][] = $body['lines'][0];
        $this->postJson('/api/office/v1/stock-adjustments', $multi, ['Idempotency-Key' => 'st012-atomic'])->assertConflict();
        $this->assertSame($afterConcurrent, $this->businessState());
        $staff = $this->reader(['inventory.adjust', 'stock.view']);
        $staff->roles()->attach(Role::query()->where('code', 'staff')->sole());
        $valid = $this->body($lots[0]);
        $this->actingAs($staff, 'web')->postJson('/api/office/v1/stock-adjustments', $valid, ['Idempotency-Key' => 'st012-staff'])->assertForbidden();
        $this->actingAs($this->reader(['stock.view']), 'web')->postJson('/api/office/v1/stock-adjustments', $valid, ['Idempotency-Key' => 'st012-no-write'])->assertForbidden();
        $this->actingAs($this->actor, 'web');
        $other = Site::factory()->create();
        $this->actor->sites()->attach($other);
        $this->opening([], $other);
        $crossSite = [...$valid, 'site_id' => $other->id];
        $crossSite['lines'][0]['expected_qty_before'] = '0.000';
        $crossSite['lines'][0]['expected_balance_version'] = 0;
        $this->postJson('/api/office/v1/stock-adjustments', $crossSite, ['Idempotency-Key' => 'st012-cross-site'])->assertUnprocessable();
        $this->beginCount($this->site);
        $this->postJson('/api/office/v1/stock-adjustments', $valid, ['Idempotency-Key' => 'st012-counting'])->assertConflict()->assertJsonPath('code', 'SITE_COUNTING_IN_PROGRESS');
        $this->assertSame(1, AdminStockAdjustment::query()->count());
    }

    public function test_office_recovery_returns_original_ack_after_later_stock_and_writer_loss_and_keeps_pat_unsupported(): void
    {
        $lots = $this->opening();
        $this->actingAs($this->actor, 'web');
        $body = $this->body($lots[0], '-1.125');
        $posted = $this->createAdjustment($body, 'st012-original');
        $this->nativeAdjustment($lots[0], '-0.125', 'st012-later');
        $this->assertSame('8.875', $this->balance($lots[0])->qty);
        $role = $this->actor->roles()->sole();
        $role->permissions()->sync(Permission::query()->where('code', 'stock.view')->pluck('id'));
        $before = $this->businessState();
        $this->getJson($this->resultUrl('st012-original'))->assertOk()->assertExactJson($posted);
        $this->assertSame('10.125', $posted['lines'][0]['qty_before']);
        $this->assertSame('9.000', $posted['lines'][0]['qty_after']);
        $this->postJson('/api/office/v1/stock-adjustments', $body, ['Idempotency-Key' => 'st012-original'])->assertOk()->assertExactJson($posted);
        $this->get('/crm/stock-adjustments/create')->assertRedirect('/crm/stock-adjustments');
        $this->getJson($this->resultUrl('missing-key'))->assertNotFound();
        $this->actingAs($this->reader(['stock.view']), 'web')->getJson($this->resultUrl('st012-original'))->assertNotFound();
        $this->assertSame($before, $this->businessState());
        $this->authenticateApiDevice($this->actor);
        $this->getJson('/api/v1/request-results?'.http_build_query(['operation' => self::OPERATION, 'request_key' => 'st012-original', 'site_id' => $this->site->id]))->assertUnprocessable();
        $this->postJson('/api/v1/stock-adjustments', ['site_id' => $this->site->id])->assertStatus(405);
    }

    public function test_malformed_or_rebound_claim_audit_and_stock_evidence_never_return_a_completed_adjustment(): void
    {
        $lots = $this->opening();
        $this->actingAs($this->actor, 'web');
        $first = $this->createAdjustment($this->body($lots[0]), 'st012-proof-one');
        $this->createAdjustment($this->body($lots[1]), 'st012-proof-two');
        $claim = RequestResult::query()->where('operation', self::OPERATION)->where('request_key', 'st012-proof-one')->sole();
        $second = RequestResult::query()->where('operation', self::OPERATION)->where('request_key', 'st012-proof-two')->sole();
        $payload = $claim->result_payload;
        $reference = $claim->result_reference;
        $postedAt = $claim->posted_at;
        $badVersion = $payload;
        $badVersion['version'] = '1';
        $badLine = $payload;
        $badLine['lines'][0]['qty_after'] = '999.000';
        foreach (['scalar', [], $badVersion, $badLine, [...$payload, 'private' => 'unexpected']] as $bad) {
            $claim->forceFill(['result_payload' => $bad])->save();
            $this->getJson($this->resultUrl('st012-proof-one'))->assertNotFound()->assertJsonPath('code', 'REQUEST_RESULT_NOT_FOUND');
        }
        $claim->forceFill(['result_payload' => $second->result_payload, 'result_reference' => $second->result_reference])->save();
        $this->getJson($this->resultUrl('st012-proof-one'))->assertNotFound();
        $claim->forceFill(['result_payload' => $payload, 'result_reference' => $reference])->save();
        $audit = AuditLog::query()->where('operation', self::OPERATION)->where('action', self::OPERATION)->where('document_id', $first['document_id'])->sole();
        $after = $audit->after_data;
        $malformed = $after;
        $malformed['version'] = 1.5;
        $audit->forceFill(['after_data' => $malformed])->save();
        $this->getJson($this->resultUrl('st012-proof-one'))->assertNotFound();
        $audit->forceFill(['after_data' => $after])->save();
        $eventKey = DB::table('stock_events')->where('id', $first['stock_event_id'])->value('idempotency_key');
        DB::table('stock_events')->where('id', $first['stock_event_id'])->update(['idempotency_key' => str_repeat('0', 64)]);
        $this->getJson($this->resultUrl('st012-proof-one'))->assertNotFound();
        DB::table('stock_events')->where('id', $first['stock_event_id'])->update(['idempotency_key' => $eventKey]);
        foreach ([['posted_at' => null], ['result_payload' => null]] as $partial) {
            $claim->forceFill([...$partial, 'result_reference' => $reference])->save();
            $this->getJson($this->resultUrl('st012-proof-one'))->assertNotFound();
            $claim->forceFill(['posted_at' => $postedAt, 'result_payload' => $payload])->save();
        }
        $this->getJson($this->resultUrl('st012-proof-one'))->assertOk()->assertExactJson($first);
    }

    public function test_snapshots_remain_coherent_and_all_lookup_and_recovery_paths_recheck_current_primary_access(): void
    {
        $lots = $this->opening();
        $this->actingAs($this->actor, 'web');
        $posted = $this->createAdjustment($this->body($lots[0]), 'st012-live');
        RequestResult::query()->create(['actor_user_id' => $this->actor->id, 'operation' => self::OPERATION, 'request_key' => 'st012-pending',
            'site_id' => $this->site->id, 'payload_hash' => str_repeat('a', 64), 'result_payload' => null, 'result_reference' => null, 'posted_at' => null]);
        $this->getJson($this->resultUrl('st012-pending'))->assertStatus(202);
        $this->getJson($this->resultUrl('st012-pending').'&actor_user_id='.$this->actor->id)->assertUnprocessable();
        $moved = false;
        DB::listen(function (QueryExecuted $event) use ($lots, &$moved): void {
            if (! $moved && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `stock_balances`')) {
                $moved = true;
                $this->nativeAdjustment($lots[0], '0.500', 'st012-during-snapshot');
            }
        });
        $frozen = $this->snapshot();
        $this->assertTrue($moved);
        $this->assertSame('14.125', $frozen['total_qty_before']);
        $current = $this->snapshot();
        $this->assertSame('14.625', $current['total_qty_before']);
        $this->assertNotSame($frozen['source_fingerprint'], $current['source_fingerprint']);
        $role = $this->actor->roles()->sole();
        $stockPermission = Permission::query()->where('code', 'stock.view')->value('id');
        $adjustPermission = Permission::query()->where('code', 'inventory.adjust')->value('id');
        $productRevoked = false;
        DB::listen(function (QueryExecuted $event) use ($role, $stockPermission, &$productRevoked): void {
            if (! $productRevoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `products`')) {
                $productRevoked = true;
                $role->permissions()->detach($stockPermission);
            }
        });
        $this->getJson($this->lookupUrl('products'))->assertForbidden();
        $this->assertTrue($productRevoked);
        $role->permissions()->attach($stockPermission);
        $snapshotRevoked = false;
        DB::listen(function (QueryExecuted $event) use ($role, $adjustPermission, &$snapshotRevoked): void {
            if (! $snapshotRevoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `stock_movements`')) {
                $snapshotRevoked = true;
                $role->permissions()->detach($adjustPermission);
            }
        });
        $this->getJson($this->snapshotUrl())->assertForbidden();
        $this->assertTrue($snapshotRevoked);
        $role->permissions()->attach($adjustPermission);
        $pendingRevoked = false;
        DB::listen(function (QueryExecuted $event) use ($role, $stockPermission, &$pendingRevoked): void {
            if (! $pendingRevoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `request_results`')) {
                $pendingRevoked = true;
                $role->permissions()->detach($stockPermission);
            }
        });
        $this->getJson($this->resultUrl('st012-pending'))->assertForbidden();
        $this->assertTrue($pendingRevoked);
        $role->permissions()->attach($stockPermission);
        $disabled = false;
        DB::listen(function (QueryExecuted $event) use (&$disabled): void {
            if (! $disabled && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `audit_logs`')) {
                $disabled = true;
                DB::table('users')->where('id', $this->actor->id)->update(['is_active' => false]);
            }
        });
        $this->getJson($this->resultUrl('st012-live'))->assertForbidden();
        $this->assertTrue($disabled);
        $this->assertDatabaseHas('admin_stock_adjustments', ['id' => $posted['document_id'], 'status' => 'POSTED']);
    }

    /** @param list<Product> $extra @return list<Lot> */
    private function opening(array $extra = [], ?Site $site = null): array
    {
        $site ??= $this->site;
        $lines = $site->is($this->site) ? [
            ['lot_code' => 'ST12-A1', 'product_id' => $this->product->id, 'condition' => 'SELLABLE', 'qty' => '10.125', 'origin_received_at' => '2026-11-20T01:00:00Z'],
            ['lot_code' => 'ST12-A1', 'product_id' => $this->product->id, 'condition' => 'HOLD', 'qty' => '2.875', 'origin_received_at' => '2026-11-20T01:00:00Z'],
            ['lot_code' => 'ST12-A2', 'product_id' => $this->product->id, 'condition' => 'SELLABLE', 'qty' => '5.000', 'origin_received_at' => '2026-11-21T01:00:00Z'],
        ] : [];
        foreach ($extra as $i => $product) {
            $lines[] = ['lot_code' => 'ST12-X'.($i + 1), 'product_id' => $product->id, 'condition' => 'SELLABLE', 'qty' => '1.000', 'origin_received_at' => '2026-11-22T01:00:00Z'];
        }
        $total = $site->is($this->site) ? 18 + count($extra) : 0;
        $saved = app(SaveOpeningBalance::class)->handle($this->actor, 'st012-opening-save-'.$site->id, ['site_id' => $site->id,
            'code' => 'OPEN-'.$site->code, 'opening_at' => '2026-12-01T16:00:00Z', 'count_confirmed' => true, 'counted_total_qty' => (string) $total, 'lines' => $lines]);
        app(PostOpeningBalance::class)->handle($this->actor, 'st012-opening-post-'.$site->id, ['opening_balance_id' => $saved['document_id'], 'version' => 1]);

        return Lot::query()->where('product_id', $this->product->id)->where('opening_balance_id', $saved['document_id'])->orderBy('fifo_at')->orderBy('id')->get()->all();
    }

    private function beginCount(Site $site): void
    {
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'st012-period', ['start_date' => '2026-12-02', 'end_date' => '2026-12-03']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'st012-period-active', ['business_period_id' => $period['document_id'], 'version' => 1]);
        $shift = app(OpenShift::class)->handle($this->actor, 'st012-shift-'.$site->id, ['site_id' => $site->id, 'business_period_id' => $period['document_id']])['document_id'];
        app(BeginStockCount::class)->handle($this->actor, 'st012-count-'.$site->id, ['site_id' => $site->id, 'expected_shift_id' => $shift, 'version' => Shift::query()->findOrFail($shift)->version]);
    }

    /** @param list<string> $permissions @param list<Site>|null $sites */
    private function reader(array $permissions, ?array $sites = null): User
    {
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->whereIn('code', $permissions)->pluck('id'));
        $reader = User::factory()->create();
        $reader->roles()->attach($role);
        $reader->sites()->attach(array_map(fn (Site $site) => $site->id, $sites ?? [$this->site]));

        return $reader;
    }

    private function balance(Lot $lot, string $condition = 'SELLABLE'): StockBalance
    {
        return StockBalance::query()->where('lot_id', $lot->id)->where('condition', $condition)->sole();
    }

    /** @return array<string,mixed> */
    private function body(Lot $lot, string $delta = '-1.000'): array
    {
        $balance = $this->balance($lot);

        return ['site_id' => $this->site->id, 'reason_id' => $this->reason->id, 'reason_text' => $this->reason->name,
            'notes' => 'Đối chiếu cân thực tế và chứng từ tại đúng sạp.', 'lines' => [['lot_id' => $lot->id, 'condition' => 'SELLABLE',
                'qty_delta' => $delta, 'expected_qty_before' => $balance->qty, 'expected_balance_version' => $balance->version]]];
    }

    /** @return array<string,mixed> */
    private function nativeAdjustment(Lot $lot, string $delta, string $key): array
    {
        $body = $this->body($lot, $delta);
        $body['lines'][0]['source_basis'] = 'Đối chiếu biên bản cân và lô gốc';

        return app(PostAdminStockAdjustment::class)->handle($this->actor, $key, $body);
    }

    /** @param array<string,mixed> $body @return array<string,mixed> */
    private function createAdjustment(array $body, string $key): array
    {
        return $this->postJson('/api/office/v1/stock-adjustments', $body, ['Idempotency-Key' => $key])->assertOk()
            ->assertJsonPath('operation', self::OPERATION)->assertJsonPath('request_key', $key)->json();
    }

    private function optionsUrl(?Site $site = null): string
    {
        return '/crm/stock-adjustments/create/options?site_id='.($site ?? $this->site)->id;
    }

    /** @param array<string,mixed> $extra */
    private function lookupUrl(string $kind, array $extra = []): string
    {
        return '/crm/stock-adjustments/create/'.$kind.'?'.http_build_query(['site_id' => $this->site->id, 'per_page' => 20, ...$extra]);
    }

    private function snapshotUrl(string $condition = 'SELLABLE'): string
    {
        return '/crm/stock-adjustments/create/snapshot?'.http_build_query(['site_id' => $this->site->id, 'product_id' => $this->product->id, 'condition' => $condition]);
    }

    /** @return array<string,mixed> */
    private function snapshot(string $condition = 'SELLABLE'): array
    {
        return $this->getJson($this->snapshotUrl($condition))->assertOk()->json();
    }

    private function resultUrl(string $key): string
    {
        return '/api/office/v1/request-results?'.http_build_query(['operation' => self::OPERATION, 'request_key' => $key, 'site_id' => $this->site->id]);
    }

    /** @return array<string,string> */
    private function businessState(): array
    {
        $result = [];
        foreach (['admin_stock_adjustments', 'admin_stock_adjustment_lines', 'stock_events', 'stock_movements', 'stock_balances',
            'lots', 'lot_cost_versions', 'lot_sale_price_suggestions', 'cash_events', 'receivable_entries', 'sales', 'request_results', 'audit_logs', 'notification_events'] as $table) {
            $rows = DB::table($table)->get()->map(fn ($row) => json_encode((array) $row, JSON_THROW_ON_ERROR))->sort()->values()->all();
            $result[$table] = hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
        }

        return $result;
    }
}
