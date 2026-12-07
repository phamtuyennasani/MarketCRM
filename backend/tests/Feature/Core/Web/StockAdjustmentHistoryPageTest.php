<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Web;

use App\Models\AuditLog;
use App\Models\Lot;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Reason;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\User;
use App\Modules\Inventory\Actions\PostAdminStockAdjustment;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Core\Sales\SalesTestCase;

/** ST013 proves public immutable history through native commands, never ledger fixtures. */
final class StockAdjustmentHistoryPageTest extends SalesTestCase
{
    private const OPERATION = 'inventory.admin-adjustment.post';

    private Reason $reason;

    private Product $otherProduct;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->withoutVite();
        $this->site->forceFill(['code' => 'H13-A', 'name' => 'Sạp Cà rốt 100% Khu_A'])->save();
        $this->product->forceFill(['code' => 'H13-P1', 'name' => 'Cà rốt'])->save();
        $this->otherProduct = Product::factory()->create(['code' => 'H13-P2', 'name' => '=SUM(1,2)']);
        $this->reason = Reason::factory()->create(['type' => 'ADJUSTMENT', 'name' => 'Đối chiếu chứng từ gốc', 'is_active' => true]);
    }

    public function test_readers_including_staff_can_read_assigned_inactive_history_without_writer_or_catalog_grants(): void
    {
        $fixture = $this->fixture();
        $other = $this->otherSite();
        $this->get('/crm/stock-adjustments')->assertRedirect('/login');
        $this->getJson($this->dataUrl())->assertUnauthorized();
        $reader = $this->reader([$this->site, $other]);
        $this->actingAs($reader, 'web');
        $before = $this->businessState();
        $this->get('/crm/stock-adjustments')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Crm/StockAdjustmentHistory')->has('initialFilters')->has('navigationKeys'));
        $all = $this->historyData();
        $this->assertEqualsCanonicalizing([$this->site->id, $other->id], $all['scope']['site_ids']);
        $this->assertSame(5, $all['records']['pagination']['total']);
        $this->assertNull($all['create_url']);
        $inactive = $this->historyData(['site_id' => $other->id]);
        $this->assertSame(1, $inactive['records']['pagination']['total']);
        $this->assertSame($other->id, $inactive['detail']['site_id']);
        $this->assertNull($inactive['detail']['reference_url']);
        $this->getJson('/crm/stock-adjustments/sites?'.http_build_query(['search' => 'khác', 'page' => 1, 'per_page' => 20]))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $other->id);
        $this->assertSame($before, $this->businessState());
        $staff = $this->reader([$this->site]);
        $staff->roles()->attach(Role::query()->where('code', 'staff')->sole());
        $this->actingAs($staff, 'web')->get('/crm/stock-adjustments')->assertOk();
        $this->getJson($this->dataUrl())->assertOk()->assertJsonPath('records.pagination.total', 4);
        $this->actingAs($this->reader([$this->site], []), 'web')->get('/crm/stock-adjustments')->assertForbidden();
        $this->assertCount(4, $fixture['docs']);
    }

    public function test_document_grain_and_any_line_kind_filters_keep_all_original_allocations_and_reference_links(): void
    {
        $fixture = $this->fixture();
        $docs = $fixture['docs'];
        $this->actingAs($this->reader(), 'web');
        $all = $this->historyData();
        $this->assertSame(4, $all['records']['pagination']['total']);
        $this->assertSame(2, $all['records']['pagination']['per_page']);
        $this->assertSame([$docs[3]['document_id'], $docs[2]['document_id']], array_column($all['records']['rows'], 'id'));
        $mixed = $this->historyData(['selected_id' => $docs[2]['document_id']])['detail'];
        $this->assertCount(4, $mixed['lines']);
        $this->assertCount(4, $mixed['movements']);
        foreach (['qty_before' => '15.750', 'qty_delta' => '0.000', 'qty_after' => '15.750'] as $field => $value) {
            $this->assertSame($value, $mixed['summary'][$field]);
        }
        $this->assertSame(['SELLABLE', 'HOLD', 'SELLABLE', 'HOLD'], array_column($mixed['lines'], 'condition'));
        $this->assertSame(['-0.125', '0.125', '-0.125', '0.125'], array_column($mixed['lines'], 'qty_delta'));
        foreach (['decrease' => 2, 'increase' => 3, 'reference' => 1] as $kind => $count) {
            $filtered = $this->historyData(['kind' => $kind]);
            $this->assertSame($count, $filtered['records']['pagination']['total']);
            if ($kind !== 'reference') {
                $selected = $this->historyData(['kind' => $kind, 'selected_id' => $docs[2]['document_id']]);
                $this->assertCount(4, $selected['detail']['lines']);
                $this->assertSame('0.000', $selected['detail']['summary']['qty_delta']);
            }
        }
        $reference = $this->historyData(['kind' => 'reference'])['detail'];
        $this->assertSame($docs[0]['document_id'], $reference['reference']['id']);
        $this->assertSame('H13-001', $reference['reference']['code']);
        $this->assertSame('0.125', $reference['lines'][0]['qty_delta']);
        $original = $this->historyData(['selected_id' => $docs[0]['document_id']]);
        $this->assertSame(2, $original['records']['pagination']['page']);
        $this->assertSame($docs[0]['document_id'], $original['detail']['id']);
        $this->assertContains(['id' => $docs[3]['document_id'], 'code' => 'H13-004'], $original['detail']['referenced_by']);
        $this->assertNull($original['detail']['reference_url']);
        $this->assertStringContainsString('linked_adjustment_id='.$docs[0]['document_id'], $original['detail']['ledger_url']);
        $this->assertStringEndsWith('#st-stock-linked-adjustment', $original['detail']['ledger_url']);
        foreach (['_export_documents', '_access_scope', 'request_key', 'payload_hash', 'unit_cost', 'cash_event_id'] as $private) {
            $this->assertStringNotContainsString('"'.$private.'"', json_encode($original, JSON_THROW_ON_ERROR));
        }
    }

    public function test_selected_document_moves_to_its_filtered_page_and_lookup_filters_remain_literal_and_scoped(): void
    {
        $fixture = $this->fixture();
        $other = $this->otherSite();
        $this->actingAs($this->reader(), 'web');
        $data = $this->historyData(['page' => 1, 'selected_id' => $fixture['docs'][0]['document_id']]);
        $this->assertSame(2, $data['records']['pagination']['page']);
        $this->assertSame($fixture['docs'][0]['document_id'], $data['detail']['id']);
        $this->assertSame(2, $this->historyData(['page' => 999])['records']['pagination']['page']);
        $this->getJson($this->dataUrl(['kind' => 'decrease', 'selected_id' => $fixture['docs'][1]['document_id']]))->assertNotFound();
        $foreign = DB::table('admin_stock_adjustments')->where('site_id', $other->id)->value('id');
        $this->getJson($this->dataUrl(['selected_id' => $foreign]))->assertNotFound();
        $this->getJson($this->dataUrl(['site_id' => $other->id]))->assertNotFound();
        foreach ([['kind' => 'transfers'], ['page' => 0], ['selected_id' => 'not-a-uuid'], ['condition' => 'HOLD'], ['from_at' => '2026-12-01']] as $invalid) {
            $this->getJson($this->dataUrl($invalid))->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR');
        }
        $this->actingAs($this->reader([$this->site, $other]), 'web');
        foreach (['%', '_', 'Cà rốt'] as $search) {
            $this->getJson('/crm/stock-adjustments/sites?'.http_build_query(['search' => $search, 'page' => 1, 'per_page' => 20]))
                ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->site->id);
        }
        $this->getJson('/crm/stock-adjustments/sites?per_page=21')->assertUnprocessable();
    }

    public function test_history_proves_the_creator_original_rows_after_later_stock_and_fails_closed_on_corrupt_evidence(): void
    {
        $fixture = $this->fixture();
        $first = $fixture['docs'][0];
        $this->nativeAdjustment($fixture['lots'][0], 'SELLABLE', '-0.125', 'h13-later-stock');
        $storedReason = $this->reason->name;
        $this->reason->forceFill(['name' => 'Tên danh mục mới', 'is_active' => false])->save();
        $this->actor->forceFill(['is_active' => false])->save();
        $reader = $this->reader();
        $this->assertNotSame($this->actor->id, $reader->id);
        $this->actingAs($reader, 'web');
        $before = $this->businessState();
        $detail = $this->historyData(['selected_id' => $first['document_id']])['detail'];
        $this->assertSame($this->actor->id, $detail['posted_by']['id']);
        $this->assertSame($storedReason, $detail['reason_text']);
        $this->assertSame('10.125', $detail['lines'][0]['qty_before']);
        $this->assertSame('9.000', $detail['lines'][0]['qty_after']);
        $this->assertSame('-1.125', $detail['movements'][0]['qty_delta']);
        $this->assertSame('8.875', $this->balance($fixture['lots'][0])->qty);
        $this->get(explode('#', $detail['ledger_url'], 2)[0])->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Crm/InventoryStock')->where('linkedAdjustment.id', $first['document_id'])
            ->where('linkedAdjustment.lines.0.qty_before', '10.125')->where('linkedAdjustment.lines.0.qty_after', '9.000'));
        $this->assertSame($before, $this->businessState());
        $claim = RequestResult::query()->where('operation', self::OPERATION)->where('request_key', 'h13-001')->sole();
        $payload = $claim->result_payload;
        $claim->forceFill(['result_payload' => [...$payload, 'version' => '1']])->save();
        $this->getJson($this->dataUrl())->assertConflict()->assertJsonPath('code', 'STOCK_ADJUSTMENT_HISTORY_SOURCE_INCONSISTENT');
        $claim->forceFill(['result_payload' => $payload])->save();
        $audit = AuditLog::query()->where('operation', self::OPERATION)->where('action', self::OPERATION)->where('document_id', $first['document_id'])->sole();
        $after = $audit->after_data;
        $audit->forceFill(['after_data' => [...$after, 'version' => 1.5]])->save();
        $this->getJson($this->dataUrl(['selected_id' => $first['document_id']]))->assertConflict()->assertJsonPath('code', 'STOCK_ADJUSTMENT_HISTORY_SOURCE_INCONSISTENT');
        $audit->forceFill(['after_data' => $after])->save();
        $this->getJson($this->dataUrl(['selected_id' => $first['document_id']]))->assertOk()->assertJsonPath('detail.lines.0.qty_after', '9.000');
    }

    public function test_one_snapshot_and_fresh_primary_authorization_cover_both_list_and_detail_projection(): void
    {
        $fixture = $this->fixture();
        $this->actingAs($this->actor, 'web');
        $appended = false;
        DB::listen(function (QueryExecuted $event) use ($fixture, &$appended): void {
            if (! $appended && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `admin_stock_adjustments`')) {
                $appended = true;
                $this->nativeAdjustment($fixture['lots'][0], 'SELLABLE', '-0.001', 'h13-during-read');
            }
        });
        $frozen = $this->historyData();
        $this->assertTrue($appended);
        $this->assertSame(4, $frozen['records']['pagination']['total']);
        $this->assertSame($fixture['docs'][3]['document_id'], $frozen['detail']['id']);
        $current = $this->historyData();
        $this->assertSame(5, $current['records']['pagination']['total']);
        $this->assertNotSame($frozen['source_fingerprint'], $current['source_fingerprint']);
        $reader = $this->reader();
        $role = $reader->roles()->sole();
        $stockPermission = Permission::query()->where('code', 'stock.view')->value('id');
        $this->actingAs($reader, 'web');
        $revoked = false;
        DB::listen(function (QueryExecuted $event) use ($role, $stockPermission, &$revoked): void {
            if (! $revoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `audit_logs`')) {
                $revoked = true;
                $role->permissions()->detach($stockPermission);
            }
        });
        $this->getJson($this->dataUrl())->assertForbidden();
        $this->assertTrue($revoked);
        $role->permissions()->attach($stockPermission);
        $disabled = false;
        DB::listen(function (QueryExecuted $event) use ($reader, &$disabled): void {
            if (! $disabled && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `admin_stock_adjustment_lines`')) {
                $disabled = true;
                DB::table('users')->where('id', $reader->id)->update(['is_active' => false]);
            }
        });
        $this->getJson($this->dataUrl(['selected_id' => $fixture['docs'][0]['document_id']]))->assertForbidden();
        $this->assertTrue($disabled);
    }

    public function test_csv_exports_every_filtered_allocation_from_page_two_and_rejects_stale_or_revoked_sources(): void
    {
        $fixture = $this->fixture();
        $reader = $this->reader();
        $this->actingAs($reader, 'web');
        $data = $this->historyData(['page' => 2, 'selected_id' => $fixture['docs'][0]['document_id']]);
        $firstPage = $this->historyData();
        $this->assertSame($firstPage['source_fingerprint'], $data['source_fingerprint']);
        $before = $this->businessState();
        $response = $this->get('/crm/stock-adjustments/export?'.http_build_query(['page' => 2, 'selected_id' => $fixture['docs'][0]['document_id'],
            'expected_source_fingerprint' => $data['source_fingerprint']]))->assertOk();
        $body = $response->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $body);
        $this->assertStringContainsString("\r\n", $body);
        $rows = $this->csvRows(substr($body, 3));
        $headers = array_values(array_filter($rows, fn (array $row): bool => ($row[0] ?? null) === 'ID phiếu'));
        $this->assertCount(1, $headers);
        $this->assertCount(26, $headers[0]);
        $exported = array_values(array_filter($rows, fn (array $row): bool => isset($row[1]) && in_array($row[1], ['H13-001', 'H13-002', 'H13-003', 'H13-004'], true)));
        $this->assertCount(7, $exported);
        $this->assertSame(4, count(array_filter($exported, fn (array $row): bool => $row[1] === 'H13-003')));
        $this->assertStringContainsString("'=SUM(1,2)", $body);
        $this->assertStringNotContainsString('_export_documents', $body);
        $this->assertStringNotContainsString('payload_hash', $body);
        $this->assertSame($before, $this->businessState());
        $this->nativeAdjustment($fixture['lots'][0], 'SELLABLE', '-0.001', 'h13-csv-changed');
        $this->getJson('/crm/stock-adjustments/export?'.http_build_query(['expected_source_fingerprint' => $data['source_fingerprint']]))
            ->assertConflict()->assertJsonPath('code', 'STOCK_ADJUSTMENT_HISTORY_SOURCE_CHANGED');
        $fresh = $this->historyData();
        $reader->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'stock.view')->value('id'));
        $this->getJson('/crm/stock-adjustments/export?'.http_build_query(['expected_source_fingerprint' => $fresh['source_fingerprint']]))->assertForbidden();
    }

    public function test_reference_action_opens_a_new_same_site_intent_and_never_negates_or_updates_original_lines(): void
    {
        $fixture = $this->fixture();
        $this->actingAs($this->actor, 'web');
        $selected = $this->historyData(['selected_id' => $fixture['docs'][0]['document_id']]);
        $this->assertSame('/crm/stock-adjustments/create', $selected['create_url']);
        $referenceUrl = $selected['detail']['reference_url'];
        $this->assertIsString($referenceUrl);
        parse_str((string) parse_url($referenceUrl, PHP_URL_QUERY), $params);
        $this->assertSame($this->site->id, $params['site_id']);
        $this->assertSame($fixture['docs'][0]['document_id'], $params['reference_adjustment_id']);
        $before = $this->businessState();
        $this->get($referenceUrl)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Crm/StockAdjustment')->where('referenceAdjustment.id', $fixture['docs'][0]['document_id'])
            ->where('referenceAdjustment.code', 'H13-001')->where('referenceAdjustment.site_id', $this->site->id));
        $this->assertSame($before, $this->businessState());
        $this->get('/crm/stock-adjustments/create?'.http_build_query(['site_id' => $this->site->id, 'reference_adjustment_id' => fake()->uuid()]))->assertNotFound();
        $other = Site::factory()->create(['code' => 'H13-CROSS']);
        $this->actor->sites()->attach($other);
        $otherLots = $this->opening($other);
        $bad = $this->body($otherLots[0], 'SELLABLE', '-0.001', $other);
        $bad['reference_adjustment_id'] = $fixture['docs'][0]['document_id'];
        $beforeCross = $this->businessState();
        $this->postJson('/api/office/v1/stock-adjustments', $bad, ['Idempotency-Key' => 'h13-cross-reference'])
            ->assertUnprocessable()->assertJsonValidationErrors('reference_adjustment_id', 'details.errors');
        $this->assertSame($beforeCross, $this->businessState());
    }

    public function test_lost_writer_can_redirect_to_history_and_recover_owned_result_but_cannot_create_a_new_adjustment(): void
    {
        $fixture = $this->fixture();
        $original = $fixture['docs'][0];
        $this->actor->roles()->sole()->permissions()->sync(Permission::query()->where('code', 'stock.view')->pluck('id'));
        $this->actingAs($this->actor, 'web');
        RequestResult::query()->create(['actor_user_id' => $this->actor->id, 'operation' => self::OPERATION, 'request_key' => 'h13-owned-pending',
            'site_id' => $this->site->id, 'payload_hash' => str_repeat('b', 64), 'result_payload' => null, 'result_reference' => null, 'posted_at' => null]);
        $before = $this->businessState();
        $this->get('/crm/stock-adjustments/create')->assertRedirect('/crm/stock-adjustments');
        $this->get('/crm/stock-adjustments/create?'.http_build_query(['site_id' => $this->site->id, 'product_id' => $this->product->id,
            'condition' => 'HOLD', 'lot_id' => $fixture['lots'][0]->id]))->assertRedirect('/crm/stock-adjustments?site_id='.$this->site->id);
        $this->get('/crm/stock-adjustments')->assertOk();
        $data = $this->historyData(['selected_id' => $original['document_id']]);
        $this->assertNull($data['create_url']);
        $this->assertNull($data['detail']['reference_url']);
        $this->getJson($this->resultUrl('h13-001'))->assertOk()->assertExactJson([...$original, 'operation' => self::OPERATION, 'request_key' => 'h13-001']);
        $this->getJson($this->resultUrl('h13-owned-pending'))->assertStatus(202)->assertJsonPath('code', 'REQUEST_IN_PROGRESS');
        $this->getJson($this->resultUrl('h13-unknown-key'))->assertNotFound()->assertJsonPath('code', 'REQUEST_RESULT_NOT_FOUND');
        $this->postJson('/api/office/v1/stock-adjustments', $this->body($fixture['lots'][0], 'SELLABLE', '-0.001'), ['Idempotency-Key' => 'h13-new-write-denied'])->assertForbidden();
        $this->assertSame($before, $this->businessState());
        $this->actingAs($this->reader(), 'web')->getJson($this->resultUrl('h13-001'))->assertNotFound();
    }

    /** @return array{lots:list<Lot>,docs:list<array<string,mixed>>} */
    private function fixture(): array
    {
        $lots = $this->opening();
        $docs = [];
        $docs[] = $this->nativeAdjustment($lots[0], 'SELLABLE', '-1.125', 'h13-001', 'H13-001');
        $docs[] = $this->nativeAdjustment($lots[0], 'SELLABLE', '0.125', 'h13-002', 'H13-002');
        $mixed = $this->body($lots[0], 'SELLABLE', '-0.125');
        $mixed['code'] = 'H13-003';
        $mixed['notes'] = '=SUM(1,2)';
        foreach ([[$lots[0], 'HOLD', '0.125'], [$lots[2], 'SELLABLE', '-0.125'], [$lots[2], 'HOLD', '0.125']] as [$lot, $condition, $delta]) {
            $mixed['lines'][] = $this->line($lot, $condition, $delta);
        }
        $docs[] = app(PostAdminStockAdjustment::class)->handle($this->actor, 'h13-003', $mixed);
        $reference = $this->body($lots[1], 'SELLABLE', '0.125');
        $reference['code'] = 'H13-004';
        $reference['reference_adjustment_id'] = $docs[0]['document_id'];
        $docs[] = app(PostAdminStockAdjustment::class)->handle($this->actor, 'h13-004', $reference);

        return compact('lots', 'docs');
    }

    private function otherSite(): Site
    {
        $site = Site::factory()->create(['code' => 'H13-B', 'name' => 'Sạp khác']);
        $this->actor->sites()->attach($site);
        $lots = $this->opening($site);
        $body = $this->body($lots[0], 'SELLABLE', '-0.500', $site);
        $body['code'] = 'H13-B-001';
        app(PostAdminStockAdjustment::class)->handle($this->actor, 'h13-b-001', $body);
        $site->forceFill(['is_active' => false])->save();

        return $site;
    }

    /** @return list<Lot> */
    private function opening(?Site $site = null): array
    {
        $site ??= $this->site;
        $lines = $site->is($this->site) ? [
            ['lot_code' => 'H13-A1', 'product_id' => $this->product->id, 'condition' => 'SELLABLE', 'qty' => '10.125', 'origin_received_at' => '2026-11-20T01:00:00Z'],
            ['lot_code' => 'H13-A1', 'product_id' => $this->product->id, 'condition' => 'HOLD', 'qty' => '2.875', 'origin_received_at' => '2026-11-20T01:00:00Z'],
            ['lot_code' => 'H13-A2', 'product_id' => $this->product->id, 'condition' => 'SELLABLE', 'qty' => '5.000', 'origin_received_at' => '2026-11-21T01:00:00Z'],
            ['lot_code' => 'H13-P2', 'product_id' => $this->otherProduct->id, 'condition' => 'SELLABLE', 'qty' => '3.750', 'origin_received_at' => '2026-11-22T01:00:00Z'],
        ] : [['lot_code' => $site->code.'-LOT', 'product_id' => $this->product->id, 'condition' => 'SELLABLE', 'qty' => '2.500', 'origin_received_at' => '2026-11-20T01:00:00Z']];
        $saved = app(SaveOpeningBalance::class)->handle($this->actor, 'h13-opening-save-'.$site->id, ['site_id' => $site->id, 'code' => 'OPEN-'.$site->code,
            'opening_at' => '2026-12-01T16:00:00Z', 'count_confirmed' => true, 'counted_total_qty' => $site->is($this->site) ? '21.750' : '2.500', 'lines' => $lines]);
        app(PostOpeningBalance::class)->handle($this->actor, 'h13-opening-post-'.$site->id, ['opening_balance_id' => $saved['document_id'], 'version' => 1]);

        return Lot::query()->where('opening_balance_id', $saved['document_id'])->orderBy('fifo_at')->orderBy('id')->get()->all();
    }

    private function balance(Lot $lot, string $condition = 'SELLABLE'): ?StockBalance
    {
        return StockBalance::query()->where('lot_id', $lot->id)->where('condition', $condition)->first();
    }

    /** @return array<string,mixed> */
    private function line(Lot $lot, string $condition, string $delta): array
    {
        $balance = $this->balance($lot, $condition);

        return ['lot_id' => $lot->id, 'condition' => $condition, 'qty_delta' => $delta, 'expected_qty_before' => $balance?->qty ?? '0.000',
            'expected_balance_version' => $balance?->version ?? 0, 'source_basis' => str_starts_with($delta, '-') ? null : 'Đối chiếu biên bản đúng lô tại sạp'];
    }

    /** @return array<string,mixed> */
    private function body(Lot $lot, string $condition, string $delta, ?Site $site = null): array
    {
        return ['site_id' => ($site ?? $this->site)->id, 'reason_id' => $this->reason->id, 'reason_text' => $this->reason->name,
            'notes' => 'Giữ nguyên chứng từ và đối chiếu tại đúng sạp.', 'lines' => [$this->line($lot, $condition, $delta)]];
    }

    /** @return array<string,mixed> */
    private function nativeAdjustment(Lot $lot, string $condition, string $delta, string $key, ?string $code = null): array
    {
        $body = $this->body($lot, $condition, $delta);
        if ($code !== null) {
            $body['code'] = $code;
        }

        return app(PostAdminStockAdjustment::class)->handle($this->actor, $key, $body);
    }

    /** @param list<Site>|null $sites @param list<string> $permissions */
    private function reader(?array $sites = null, array $permissions = ['stock.view']): User
    {
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->whereIn('code', $permissions)->pluck('id'));
        $reader = User::factory()->create();
        $reader->roles()->attach($role);
        $reader->sites()->attach(array_map(fn (Site $site) => $site->id, $sites ?? [$this->site]));

        return $reader;
    }

    /** @param array<string,mixed> $filters */
    private function dataUrl(array $filters = []): string
    {
        return '/crm/stock-adjustments/data?'.http_build_query($filters);
    }

    /** @param array<string,mixed> $filters @return array<string,mixed> */
    private function historyData(array $filters = []): array
    {
        return $this->getJson($this->dataUrl($filters))->assertOk()->json();
    }

    private function resultUrl(string $key): string
    {
        return '/api/office/v1/request-results?'.http_build_query(['operation' => self::OPERATION, 'request_key' => $key, 'site_id' => $this->site->id]);
    }

    /** @return list<array<int,string|null>> */
    private function csvRows(string $contents): array
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $contents);
        rewind($stream);
        $rows = [];
        while (($row = fgetcsv($stream, escape: '')) !== false) {
            $rows[] = $row;
        }
        fclose($stream);

        return $rows;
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
