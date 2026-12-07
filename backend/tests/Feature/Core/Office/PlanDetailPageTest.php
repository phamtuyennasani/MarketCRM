<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Office;

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Product;
use App\Models\PurchasePlan;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Site;
use App\Models\Supplier;
use App\Models\User;
use App\Modules\Purchasing\Actions\PostAdminDirectReceipt;
use App\Modules\Purchasing\PurchasePlanCommands;
use App\Support\Crm\LotPricingFilters;
use App\Support\Crm\LotPricingReadModel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Core\Sales\SalesTestCase;

/** Native Office receipts establish stock proof; ST010 exposes detail and close-short only. */
final class PlanDetailPageTest extends SalesTestCase
{
    private const string CLOSE = 'purchasing.purchase-plan.close-short';

    private Supplier $supplier;

    private Product $otherProduct;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->withoutVite();
        $this->supplier = Supplier::factory()->create(['code' => 'NCC-ST010', 'name' => 'Nhà cung cấp riêng ST010']);
        $this->product->update(['code' => 'ST010-A', 'name' => 'Bắp cải']);
        $this->otherProduct = Product::factory()->create(['code' => 'ST010-B', 'name' => 'Cà rốt']);
    }

    public function test_plan_detail_proves_native_receipts_and_clamps_each_line_without_offsetting_shortage(): void
    {
        $fixture = $this->partialFixture();
        $plan = $fixture['plan'];
        $this->get($this->pageUrl('PLAN', $plan->id))->assertRedirect('/login');
        $this->actingAs($this->actor, 'web')->get($this->pageUrl('PLAN', $plan->id))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Crm/PlanDetail', false)
                ->where('kind', 'PLAN')->where('documentId', $plan->id)->where('dataUrl', $this->dataUrl('PLAN', $plan->id))->etc());
        $before = $this->protectedState();
        $data = $this->data('PLAN', $plan->id);
        $this->assertSame('PLAN', $data['kind']);
        $this->assertSame('PARTIAL', $data['document']['status']);
        $this->assertSame(3, $data['document']['version']);
        $this->assertSame('20.000', $data['progress']['planned_qty']);
        $this->assertSame('16.000', $data['progress']['received_qty']);
        $this->assertSame('6.000', $data['progress']['remaining_qty']);
        $this->assertTrue($data['progress']['condition_breakdown_available']);
        $this->assertSame('12.000', $data['progress']['sellable_qty']);
        $this->assertSame('4.000', $data['progress']['hold_qty']);
        $lines = collect($data['lines'])->keyBy('id');
        $native = $plan->lines()->orderBy('line_no')->get();
        $this->assertSame('12.000', $lines[$native[0]->id]['received_qty']);
        $this->assertSame('0.000', $lines[$native[0]->id]['remaining_qty']);
        $this->assertSame('4.000', $lines[$native[1]->id]['received_qty']);
        $this->assertSame('6.000', $lines[$native[1]->id]['remaining_qty']);
        $this->assertSame('0.0000', $lines[$native[0]->id]['optional_expected_cost']);
        $this->assertNull($lines[$native[1]->id]['optional_expected_cost']);
        $this->assertSame('2026-12-04', $lines[$native[0]->id]['expected_date']);
        $this->assertSame('2026-12-05', $lines[$native[1]->id]['expected_date']);
        $this->assertTrue($data['receipts']['available']);
        $this->assertSame(1, $data['receipts']['total']);
        $this->assertSame($fixture['receipt']['document_id'], $data['receipts']['rows'][0]['id']);
        $this->assertSame('OFFICE_PLAN', $data['receipts']['rows'][0]['source_kind']);
        $this->assertSame('OFFICE', $data['receipts']['rows'][0]['receipt_channel']);
        $this->assertSame($this->actor->id, $data['receipts']['rows'][0]['received_by']['id']);
        $this->assertSame('16.000', $data['receipts']['rows'][0]['total_qty']);
        $this->assertTrue($data['receipts']['rows'][0]['has_discrepancy']);
        $actual = collect($data['receipts']['rows'][0]['lines'])->keyBy('condition');
        $this->assertSame('KNOWN', $actual['SELLABLE']['lot']['cost_status']);
        $this->assertSame('0.0000', $actual['SELLABLE']['lot']['unit_cost']);
        $this->assertSame('PENDING', $actual['HOLD']['lot']['cost_status']);
        $this->assertNull($actual['HOLD']['lot']['unit_cost']);
        $this->assertTrue($data['permissions']['close_short']);
        $this->assertTrue($data['permissions']['enter_costs']);
        $this->assertSame('/crm/lot-costs/'.$actual['HOLD']['lot']['id'].'/focus', parse_url($data['cost_url'], PHP_URL_PATH));
        $this->assertSame($before, $this->protectedState());
    }

    public function test_minimal_plan_read_preserves_proven_quantities_while_masking_history_supplier_and_costs(): void
    {
        $fixture = $this->partialFixture();
        $plan = $fixture['plan'];
        foreach (['purchase-plans.view', 'goods-receipts.create', 'goods-receipts.view'] as $grant) {
            $reader = $this->reader([$grant]);
            $this->actingAs($reader, 'web');
            $data = $this->data('PLAN', $plan->id);
            $this->assertSame('16.000', $data['progress']['received_qty']);
            $this->assertSame('6.000', $data['progress']['remaining_qty']);
            $this->assertFalse($data['scope']['supplier_available']);
            $this->assertFalse($data['scope']['costs_available']);
            $this->assertNull($data['supplier']);
            $this->assertNull($data['cost_url']);
            $this->assertFalse($data['permissions']['close_short']);
            $this->assertFalse($data['permissions']['enter_costs']);
            foreach ($data['lines'] as $line) {
                $this->assertFalse($line['expected_cost_available']);
                $this->assertNull($line['optional_expected_cost']);
            }
            $encoded = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            $this->assertStringNotContainsString($this->supplier->name, $encoded);
            if ($grant !== 'goods-receipts.view') {
                $this->assertFalse($data['receipts']['available']);
                $this->assertNull($data['receipts']['total']);
                $this->assertSame([], $data['receipts']['rows']);
                $this->assertFalse($data['progress']['condition_breakdown_available']);
                $this->assertNull($data['progress']['sellable_qty']);
                $this->assertNull($data['progress']['hold_qty']);
                $this->assertStringNotContainsString('ST010-DELIVERY-1', $encoded);
                $this->assertStringNotContainsString('Ghi chú phiếu nhận riêng', $encoded);
                $this->assertStringNotContainsString($fixture['receipt']['document_id'], $encoded);
            }
        }
        $reader = $this->reader(['purchase-plans.view', 'suppliers.view', 'costs.view']);
        $this->actingAs($reader, 'web');
        $data = $this->data('PLAN', $plan->id);
        $this->assertTrue($data['scope']['supplier_available']);
        $this->assertSame($this->supplier->id, $data['supplier']['id']);
        $this->assertTrue($data['scope']['costs_available']);
        $this->assertSame('0.0000', $data['lines'][0]['optional_expected_cost']);
        $this->assertNull($data['lines'][1]['optional_expected_cost']);
        $this->assertFalse($data['receipts']['available']);
        $this->site->update(['is_active' => false]);
        $this->assertSame('16.000', $this->data('PLAN', $plan->id)['progress']['received_qty']);
        $this->assertFalse($this->data('PLAN', $plan->id)['permissions']['close_short']);
        $reader->sites()->detach($this->site);
        $this->getJson($this->dataUrl('PLAN', $plan->id))->assertForbidden();
        $managerOnly = $this->reader(['purchase-plans.manage']);
        $this->actingAs($managerOnly, 'web')->getJson($this->dataUrl('PLAN', $plan->id))->assertForbidden();
    }

    public function test_receipt_routes_are_actual_only_and_read_only_for_standalone_and_plan_linked_receipts(): void
    {
        $fixture = $this->partialFixture();
        $direct = app(PostAdminDirectReceipt::class)->handle($this->actor, 'st010-direct', [
            'site_id' => $this->site->id, 'supplier_id' => $this->supplier->id, 'delivery_ref' => 'ST010-DIRECT',
            'lines' => [['product_id' => $this->product->id, 'accepted_qty' => '3.125', 'unit_cost' => '0']]]);
        $reader = $this->reader(['goods-receipts.view']);
        $this->actingAs($reader, 'web');
        $before = $this->protectedState();
        foreach ([[$fixture['receipt']['document_id'], '16.000'], [$direct['document_id'], '3.125']] as [$id, $qty]) {
            $this->get($this->pageUrl('RECEIPT', $id))->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page->component('Crm/PlanDetail', false)
                    ->where('kind', 'RECEIPT')->where('documentId', $id)->etc());
            $data = $this->data('RECEIPT', $id);
            $this->assertSame('RECEIPT', $data['kind']);
            $this->assertSame('POSTED', $data['document']['status']);
            $this->assertNull($data['document']['expected_date']);
            $this->assertFalse($data['progress']['planned_available']);
            $this->assertFalse($data['progress']['remaining_available']);
            $this->assertNull($data['progress']['planned_qty']);
            $this->assertNull($data['progress']['remaining_qty']);
            $this->assertSame($qty, $data['progress']['received_qty']);
            $this->assertFalse($data['permissions']['close_short']);
            $this->assertFalse($data['permissions']['receive']);
            foreach ($data['lines'] as $line) {
                $this->assertNull($line['planned_qty']);
                $this->assertNull($line['remaining_qty']);
                $this->assertNull($line['expected_date']);
                $this->assertFalse($line['expected_cost_available']);
                $this->assertNull($line['optional_expected_cost']);
            }
        }
        $this->assertSame($before, $this->protectedState());
        $planOnly = $this->reader(['purchase-plans.view']);
        $this->actingAs($planOnly, 'web')->getJson($this->dataUrl('RECEIPT', $direct['document_id']))->assertForbidden();
        $reader->sites()->detach();
        $this->actingAs($reader, 'web')->getJson($this->dataUrl('RECEIPT', $fixture['receipt']['document_id']))->assertForbidden();
    }

    public function test_snapshot_and_final_primary_grants_keep_plan_receipts_and_private_masks_coherent(): void
    {
        $fixture = $this->partialFixture();
        $plan = $fixture['plan'];
        $this->actingAs($this->actor, 'web');
        $changed = false;
        DB::listen(function (QueryExecuted $event) use ($plan, &$changed): void {
            if (! $changed && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `purchase_plans`')) {
                $changed = true;
                $this->receive($plan, 'ST010-LATER', ['0', '2']);
            }
        });
        $data = $this->data('PLAN', $plan->id);
        $this->assertTrue($changed);
        $this->assertSame(3, $data['document']['version']);
        $this->assertSame('16.000', $data['progress']['received_qty']);
        $this->assertSame(1, $data['receipts']['total']);
        $next = $this->data('PLAN', $plan->id);
        $this->assertSame(4, $next['document']['version']);
        $this->assertSame('18.000', $next['progress']['received_qty']);
        $this->assertSame('4.000', $next['progress']['remaining_qty']);
        $this->assertSame(2, $next['receipts']['total']);
        $this->assertNotSame($data['source_fingerprint'], $next['source_fingerprint']);
        $reader = $this->reader(['purchase-plans.view', 'goods-receipts.view', 'suppliers.view', 'costs.view']);
        $role = $reader->roles()->sole();
        $this->actingAs($reader, 'web');
        $revoked = false;
        DB::listen(function (QueryExecuted $event) use ($role, &$revoked): void {
            if (! $revoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `goods_receipt_lines`')) {
                $revoked = true;
                $role->permissions()->detach(Permission::query()->whereIn('code', ['suppliers.view', 'costs.view'])->pluck('id'));
            }
        });
        $this->getJson($this->dataUrl('PLAN', $plan->id))->assertForbidden();
        $this->assertTrue($revoked);
        $masked = $this->data('PLAN', $plan->id);
        $this->assertFalse($masked['scope']['supplier_available']);
        $this->assertFalse($masked['scope']['costs_available']);
        $disabled = false;
        DB::listen(function (QueryExecuted $event) use ($reader, &$disabled): void {
            if (! $disabled && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `goods_receipt_lines`')) {
                $disabled = true;
                DB::table('users')->where('id', $reader->id)->update(['is_active' => false]);
            }
        });
        $this->getJson($this->dataUrl('PLAN', $plan->id))->assertForbidden();
        $this->assertTrue($disabled);
    }

    public function test_native_office_close_requires_reason_version_and_idempotency_without_inventory_changes(): void
    {
        $fixture = $this->partialFixture();
        $plan = $fixture['plan'];
        $this->actingAs($this->actor, 'web');
        $before = $this->inventoryState();
        $body = ['site_id' => $this->site->id, 'version' => 3, 'reason' => "Nhà cung cấp không giao tiếp.\nBằng chứng: xác nhận chuyến ST010."];
        $url = '/api/office/v1/purchase-plans/'.$plan->id.'/close-short';
        foreach ([['reason' => ''], ['reason' => str_repeat('x', 1001)], ['evidence' => 'Không phải field native']] as $index => $change) {
            $this->postJson($url, [...$body, ...$change], ['Idempotency-Key' => 'st010-invalid-close-'.$index])->assertUnprocessable();
            $this->assertDatabaseMissing('request_results', ['request_key' => 'st010-invalid-close-'.$index]);
        }
        $this->postJson($url, $body)->assertUnprocessable();
        $this->postJson($url, [...$body, 'version' => 2], ['Idempotency-Key' => 'st010-close'])->assertConflict()
            ->assertJsonPath('code', 'PURCHASE_PLAN_VERSION_CONFLICT');
        $this->assertDatabaseMissing('request_results', ['request_key' => 'st010-close']);
        $result = $this->postJson($url, $body, ['Idempotency-Key' => 'st010-close'])->assertOk()
            ->assertJsonPath('status', 'CLOSED_SHORT')->assertJsonPath('version', 4)->assertJsonPath('operation', self::CLOSE)->json();
        $this->assertEquals($result, $this->postJson($url, [...$body, 'request_key' => 'st010-close'])->assertOk()->json());
        $this->postJson($url, [...$body, 'reason' => 'Đổi lý do'], ['Idempotency-Key' => 'st010-close'])->assertConflict()
            ->assertJsonPath('code', 'REQUEST_KEY_CONFLICT');
        $this->assertSame(1, RequestResult::query()->where('operation', self::CLOSE)->where('request_key', 'st010-close')->count());
        $this->assertSame(2, AuditLog::query()->where('operation', self::CLOSE)->where('request_key', 'st010-close')->count());
        $data = $this->data('PLAN', $plan->id);
        $this->assertSame('CLOSED_SHORT', $data['document']['status']);
        $this->assertSame($body['reason'], $data['document']['close_reason']);
        $this->assertSame('16.000', $data['progress']['received_qty']);
        $this->assertSame('6.000', $data['progress']['remaining_qty']);
        $this->assertFalse($data['permissions']['close_short']);
        $this->assertSame($before, $this->inventoryState());
        $empty = $this->plan('ST010-SENT-NO-RECEIPT');
        $noHistory = $this->data('PLAN', $empty->id);
        $this->assertSame('0.000', $noHistory['progress']['received_qty']);
        $this->assertTrue($noHistory['permissions']['close_short']);
        $this->postJson('/api/office/v1/purchase-plans/'.$empty->id.'/close-short',
            ['site_id' => $this->site->id, 'version' => 2, 'reason' => 'Dừng chuyến trước khi nhận.'], ['Idempotency-Key' => 'st010-close-empty'])
            ->assertOk()->assertJsonPath('status', 'CLOSED_SHORT')->assertJsonPath('version', 3);
        $this->assertSame($before, $this->inventoryState());
        $reader = $this->reader(['purchase-plans.view']);
        $this->actingAs($reader, 'web')->postJson($url, [...$body, 'version' => 4], ['Idempotency-Key' => 'st010-denied-close'])->assertForbidden();
        $this->assertDatabaseMissing('request_results', ['request_key' => 'st010-denied-close']);
    }

    public function test_typed_office_close_recovery_requires_owned_current_read_and_rechecks_pending_and_completed_results(): void
    {
        $fixture = $this->partialFixture();
        $plan = $fixture['plan'];
        $this->actingAs($this->actor, 'web');
        $body = ['site_id' => $this->site->id, 'version' => 3, 'reason' => 'Ngừng nhận phần thiếu.'];
        $original = $this->postJson('/api/office/v1/purchase-plans/'.$plan->id.'/close-short', $body,
            ['Idempotency-Key' => 'st010-recover-close'])->assertOk()->json();
        RequestResult::query()->create(['operation' => self::CLOSE, 'request_key' => 'st010-close-pending', 'actor_user_id' => $this->actor->id,
            'site_id' => $this->site->id, 'payload_hash' => str_repeat('b', 64)]);
        $role = $this->actor->roles()->sole();
        $role->permissions()->sync(Permission::query()->where('code', 'purchase-plans.view')->pluck('id'));
        $before = $this->protectedState();
        $this->assertEquals($original, $this->getJson($this->resultUrl('st010-recover-close'))->assertOk()->json());
        $this->getJson($this->resultUrl('st010-close-pending'))->assertStatus(202)->assertHeader('Retry-After', '1')->assertJsonPath('code', 'REQUEST_IN_PROGRESS');
        $this->getJson($this->resultUrl('st010-no-result'))->assertNotFound()->assertJsonPath('code', 'REQUEST_RESULT_NOT_FOUND');
        $this->assertSame($before, $this->protectedState());
        $other = $this->reader(['purchase-plans.view']);
        $this->actingAs($other, 'web')->getJson($this->resultUrl('st010-recover-close'))->assertNotFound();
        $this->actingAs($this->actor, 'web');
        $foreign = Site::factory()->create();
        $this->actor->sites()->attach($foreign);
        $this->getJson($this->resultUrl('st010-recover-close', $foreign))->assertNotFound();
        $this->getJson($this->resultUrl('st010-recover-close').'&actor_user_id='.$other->id)->assertUnprocessable();
        $revoked = false;
        DB::listen(function (QueryExecuted $event) use ($role, &$revoked): void {
            if (! $revoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `request_results`')) {
                $revoked = true;
                $role->permissions()->detach();
            }
        });
        $this->getJson($this->resultUrl('st010-close-pending'))->assertForbidden();
        $this->assertTrue($revoked);
        $role->permissions()->attach(Permission::query()->where('code', 'purchase-plans.view')->value('id'));
        $disabled = false;
        DB::listen(function (QueryExecuted $event) use (&$disabled): void {
            if (! $disabled && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `audit_logs`')) {
                $disabled = true;
                DB::table('users')->where('id', $this->actor->id)->update(['is_active' => false]);
            }
        });
        $this->getJson($this->resultUrl('st010-recover-close'))->assertForbidden();
        $this->assertTrue($disabled);
    }

    public function test_unproven_receipt_quantities_and_malformed_close_claim_or_audit_never_escape_as_valid_facts(): void
    {
        $fixture = $this->partialFixture();
        $plan = $fixture['plan'];
        $this->actingAs($this->actor, 'web');
        $receiptClaim = RequestResult::query()->where('operation', PostAdminDirectReceipt::RECEIVE_PLAN_OPERATION)
            ->where('result_reference', $fixture['receipt']['document_id'])->sole();
        $nativeReceipt = $receiptClaim->result_payload;
        $receiptClaim->update(['result_payload' => [...$nativeReceipt, 'total_qty' => '15.000']]);
        $this->getJson($this->dataUrl('PLAN', $plan->id))->assertConflict()->assertJsonPath('code', 'PLAN_DETAIL_SOURCE_INCONSISTENT');
        $minimal = $this->reader(['purchase-plans.view']);
        $response = $this->actingAs($minimal, 'web')->getJson($this->dataUrl('PLAN', $plan->id))->assertConflict()
            ->assertJsonPath('code', 'PLAN_DETAIL_SOURCE_INCONSISTENT');
        $this->assertStringNotContainsString('ST010-DELIVERY-1', $response->getContent());
        $this->actingAs($this->actor, 'web');
        $receiptClaim->update(['result_payload' => $nativeReceipt]);
        $line = $plan->lines()->orderBy('line_no')->get()[1];
        $line->update(['received_qty' => '5.000']);
        $this->getJson($this->dataUrl('PLAN', $plan->id))->assertConflict()->assertJsonPath('code', 'PLAN_DETAIL_SOURCE_INCONSISTENT');
        $line->update(['received_qty' => '4.000']);
        $first = $this->close($plan, 'st010-proof-close');
        $otherPlan = $this->plan('ST010-OTHER-CLOSED');
        $second = $this->close($otherPlan, 'st010-other-close');
        $claim = RequestResult::query()->where('operation', self::CLOSE)->where('request_key', 'st010-proof-close')->sole();
        $native = $claim->result_payload;
        foreach (['scalar-json', 7, [], [...$native, 'version' => 4.5], [...$native, 'version' => '4'],
            [...$native, 'status' => 'PARTIAL'], [...$native, 'private_data' => 'must-not-escape']] as $invalid) {
            $claim->update(['result_payload' => $invalid]);
            $response = $this->getJson($this->resultUrl('st010-proof-close'))->assertNotFound()->assertJsonPath('code', 'REQUEST_RESULT_NOT_FOUND');
            $this->assertStringNotContainsString('must-not-escape', $response->getContent());
        }
        $claim->update(['result_reference' => $second['document_id'], 'result_payload' => [
            'document_id' => $second['document_id'], 'status' => 'CLOSED_SHORT', 'version' => $second['version']]]);
        $this->getJson($this->resultUrl('st010-proof-close'))->assertNotFound();
        $claim->update(['result_reference' => $first['document_id'], 'result_payload' => $native]);
        $audit = AuditLog::query()->where('operation', self::CLOSE)->where('request_key', 'st010-proof-close')->where('action', self::CLOSE)->sole();
        $before = $audit->before_data;
        $audit->update(['before_data' => [...$before, 'status' => 'DRAFT']]);
        $this->getJson($this->resultUrl('st010-proof-close'))->assertNotFound();
        $audit->update(['before_data' => $before]);
        $after = $audit->after_data;
        $audit->update(['after_data' => [...$after, 'version' => 4.5]]);
        $this->getJson($this->resultUrl('st010-proof-close'))->assertNotFound();
        $audit->update(['after_data' => $after]);
        $this->assertEquals($first, $this->getJson($this->resultUrl('st010-proof-close'))->assertOk()->json());
    }

    public function test_exact_lot_cost_link_resolves_page_and_fragment_with_current_rights_without_writing_prices(): void
    {
        $this->partialFixture();
        for ($index = 1; $index <= 5; $index++) {
            app(PostAdminDirectReceipt::class)->handle($this->actor, 'st010-focus-receipt-'.$index,
                ['site_id' => $this->site->id, 'supplier_id' => $this->supplier->id, 'delivery_ref' => 'ST010-FOCUS-'.$index,
                    'lines' => [['product_id' => $this->product->id, 'accepted_qty' => '1']]]);
        }
        $this->actingAs($this->actor, 'web');
        $filters = app(LotPricingFilters::class)->parse(['site_id' => $this->site->id, 'status' => 'ALL', 'include_sold_out' => true]);
        $all = app(LotPricingReadModel::class)->read($this->actor, $filters, true);
        $rows = $all['_export_rows'];
        $index = count($rows) - 1;
        $this->assertGreaterThanOrEqual(4, $index);
        $lot = $rows[$index]['id'];
        $query = [...$all['filters'], 'page' => intdiv($index, 4) + 1, 'history_page' => 1];
        $expected = '/crm/lot-costs?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986).'#lot-'.$lot.'-cost';
        $url = '/crm/lot-costs/'.$lot.'/focus?site_id='.$this->site->id;
        $before = $this->protectedState();
        $this->get($url)->assertRedirect($expected);
        $this->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => Inertia::getVersion()])
            ->assertStatus(409)->assertHeader('X-Inertia-Location', $expected);
        $page = $this->getJson('/crm/lot-costs/data?'.http_build_query($query))->assertOk()->json();
        $this->assertSame($query['page'], $page['rows']['pagination']['page']);
        $this->assertTrue(collect($page['rows']['data'])->contains('id', $lot));
        $this->assertSame($before, $this->protectedState());
        $reader = $this->reader(['costs.view']);
        $this->actingAs($reader, 'web')->get($url)->assertForbidden();
        $this->getJson('/crm/lot-costs/'.$lot.'/focus')->assertUnprocessable();
        $this->getJson($url.'&lot_id='.$lot)->assertUnprocessable();
        $role = $reader->roles()->sole();
        $role->permissions()->attach(Permission::query()->where('code', 'costs.manage')->value('id'));
        $this->get('/crm/lot-costs/00000000-0000-4000-8000-000000000001/focus?site_id='.$this->site->id)->assertNotFound();
        $reader->sites()->detach();
        $this->get($url)->assertForbidden();
    }

    /** @return array{plan:PurchasePlan,receipt:array<string,mixed>} */
    private function partialFixture(): array
    {
        $this->stock([]);
        $plan = $this->plan('ST010-PARTIAL');
        $receipt = $this->receive($plan, 'ST010-DELIVERY-1', ['12', '4']);
        $plan->refresh();

        return compact('plan', 'receipt');
    }

    private function plan(string $code): PurchasePlan
    {
        $commands = app(PurchasePlanCommands::class);
        $saved = $commands->save($this->actor, 'save-'.$code, ['site_id' => $this->site->id, 'supplier_id' => $this->supplier->id,
            'code' => $code, 'expected_date' => '2026-12-03', 'notes' => 'Giao theo kế hoạch.',
            'lines' => [
                ['product_id' => $this->product->id, 'planned_qty' => '10', 'expected_date' => '2026-12-04', 'optional_expected_cost' => '0'],
                ['product_id' => $this->otherProduct->id, 'planned_qty' => '10', 'expected_date' => '2026-12-05'],
            ]]);
        $commands->send($this->actor, $saved['document_id'], 'send-'.$code, ['site_id' => $this->site->id, 'version' => 1]);

        return PurchasePlan::query()->findOrFail($saved['document_id']);
    }

    /** @param list<string> $quantities @return array<string,mixed> */
    private function receive(PurchasePlan $plan, string $delivery, array $quantities): array
    {
        $plan->refresh();
        $lines = [];
        foreach ($plan->lines()->orderBy('line_no')->get() as $index => $line) {
            if ($quantities[$index] !== '0') {
                $lines[] = ['purchase_plan_line_id' => $line->id, 'accepted_qty' => $quantities[$index],
                    'condition' => $index === 0 ? 'SELLABLE' : 'HOLD', 'discrepancy_note' => 'Thực nhận theo cân xác nhận ST010.',
                    ...($index === 0 ? ['unit_cost' => '0'] : [])];
            }
        }

        return app(PostAdminDirectReceipt::class)->receivePlan($this->actor, $plan->id, 'receive-'.$delivery,
            ['site_id' => $this->site->id, 'version' => $plan->version, 'delivery_ref' => $delivery,
                'notes' => 'Ghi chú phiếu nhận riêng', 'lines' => $lines]);
    }

    /** @return array<string,mixed> */
    private function close(PurchasePlan $plan, string $key): array
    {
        $plan->refresh();

        return $this->postJson('/api/office/v1/purchase-plans/'.$plan->id.'/close-short',
            ['site_id' => $this->site->id, 'version' => $plan->version, 'reason' => 'Ngừng giao phần còn lại.'], ['Idempotency-Key' => $key])
            ->assertOk()->assertJsonPath('status', 'CLOSED_SHORT')->json();
    }

    /** @param list<string> $permissions */
    private function reader(array $permissions): User
    {
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->whereIn('code', $permissions)->pluck('id'));
        $reader = User::factory()->create();
        $reader->roles()->attach($role);
        $reader->sites()->attach($this->site);

        return $reader;
    }

    private function pageUrl(string $kind, string $id): string
    {
        return '/crm/'.($kind === 'PLAN' ? 'purchase-plans' : 'goods-receipts').'/'.$id;
    }

    private function dataUrl(string $kind, string $id): string
    {
        return $this->pageUrl($kind, $id).'/stitch-data';
    }

    /** @return array<string,mixed> */
    private function data(string $kind, string $id): array
    {
        return $this->getJson($this->dataUrl($kind, $id))->assertOk()->json();
    }

    private function resultUrl(string $key, ?Site $site = null): string
    {
        return '/api/office/v1/request-results?'.http_build_query(['operation' => self::CLOSE, 'request_key' => $key,
            'site_id' => ($site ?? $this->site)->id]);
    }

    /** @return array<string,string> */
    private function inventoryState(): array
    {
        return $this->digests(['goods_receipts', 'goods_receipt_lines', 'lots', 'lot_cost_versions', 'lot_sale_price_suggestions', 'lot_valuation_requests', 'stock_events', 'stock_movements', 'stock_balances', 'cash_events', 'receivable_entries']);
    }

    /** @return array<string,string> */
    private function protectedState(): array
    {
        return [...$this->inventoryState(), ...$this->digests(['purchase_plans', 'purchase_plan_lines', 'request_results', 'audit_logs', 'notification_events'])];
    }

    /** @param list<string> $tables @return array<string,string> */
    private function digests(array $tables): array
    {
        $result = [];
        foreach ($tables as $table) {
            $rows = DB::table($table)->get()->map(fn ($row) => json_encode((array) $row, JSON_THROW_ON_ERROR))->sort()->values()->all();
            $result[$table] = hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
        }

        return $result;
    }
}
