<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Office;

use App\Models\Permission;
use App\Models\PurchasePlan;
use App\Models\Role;
use App\Models\Site;
use App\Models\Supplier;
use App\Models\User;
use App\Modules\Purchasing\Actions\PostAdminDirectReceipt;
use App\Modules\Purchasing\Actions\ReceiveGoods;
use App\Modules\Purchasing\PurchasePlanCommands;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Core\Sales\SalesTestCase;
use Tests\Support\TestSchemaLifecycle;

/** ST-002 uses committed native purchasing commands only in the guarded test database. */
final class PurchasingPageTest extends SalesTestCase
{
    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->supplier = Supplier::factory()->create(['name' => 'Nhà cung cấp riêng 100%']);
    }

    public function test_unified_rows_count_actual_receipts_once_and_summaries_cover_the_filtered_scope(): void
    {
        $fixture = $this->purchasingFixture();
        $this->actingAs($this->actor, 'web');
        $data = $this->data();
        $this->assertSame('CURRENT_STATE', $data['basis']);
        $this->assertSame(['page' => 1, 'last_page' => 2, 'total' => 7, 'per_page' => 4], $data['records']['pagination']);
        $this->assertCount(4, $data['records']['data']);
        $this->assertSame(['available' => true, 'count' => 1], $data['summary']['drafts']);
        $this->assertSame(['available' => true, 'count' => 1, 'planned_qty' => '50.000'], $data['summary']['waiting']);
        $this->assertSame(['available' => true, 'count' => 4, 'field_count' => 1,
            'office_direct_count' => 1, 'office_plan_count' => 2], $data['summary']['confirmed']);
        $this->assertSame(['available' => true, 'count' => 1, 'remaining_qty' => '30.000',
            'preview' => ['code' => 'PLAN-PARTIAL', 'remaining_qty' => '30.000']], $data['summary']['shortages']);
        $second = $this->data(['page' => 2]);
        $this->assertSame($data['summary'], $second['summary']);
        $rows = collect([...$data['records']['data'], ...$second['records']['data']]);
        $this->assertSame(7, $rows->pluck('id')->unique()->count());
        $direct = $rows->where('kind', 'DIRECT_RECEIPT')->sole();
        $this->assertSame($fixture['direct']['document_id'], $direct['id']);
        $this->assertSame('ADMIN_DIRECT', $direct['source_kind']);
        $this->assertNull($direct['planned_qty']);
        $this->assertNull($direct['expected_date']);
        $this->assertSame('5.000', $direct['received_qty']);
        $this->assertFalse($rows->contains('id', $fixture['direct']['plan_id']));
        $partial = $rows->where('id', $fixture['partial']->id)->sole();
        $this->assertSame('70.000', $partial['received_qty']);
        $this->assertSame('30.000', $partial['remaining_qty']);
        $this->assertSame(2, $partial['receipt_count']);
        $this->assertEqualsCanonicalizing(['DELIVERY-FIELD', 'DELIVERY-PLAN'], $partial['delivery_refs']);
        $this->assertTrue($partial['shortage_open']);
        $this->assertTrue($rows->contains('raw_status', 'CANCELLED'));
        foreach ($rows as $row) {
            $this->assertSame('/crm/'.($row['kind'] === 'PLAN' ? 'purchase-plans/' : 'goods-receipts/').$row['id'], $row['detail_url']);
            $this->assertStringStartsWith('/api/office/v1/', $row['detail_api_url']);
        }
        $short = $this->data(['status' => 'SHORT']);
        $this->assertSame(2, $short['records']['pagination']['total']);
        $this->assertSame(1, $short['summary']['shortages']['count']);
        $this->assertSame(2, $short['summary']['confirmed']['count']);
        $closed = collect($short['records']['data'])->where('raw_status', 'CLOSED_SHORT')->sole();
        $this->assertSame('25.000', $closed['remaining_qty']);
        $this->assertFalse($closed['shortage_open']);
        $this->assertFalse($closed['permissions']['receive']);
        $confirmed = $this->data(['status' => 'CONFIRMED']);
        $this->assertSame(2, $confirmed['records']['pagination']['total']);
        $this->assertSame(2, $confirmed['summary']['confirmed']['count']);
        $this->assertSame(0, $confirmed['summary']['waiting']['count']);
        $this->assertSame(0, $confirmed['summary']['shortages']['count']);
        $this->assertSame(1, $this->data(['status' => 'DRAFT'])['summary']['drafts']['count']);
        $waiting = $this->data(['status' => 'WAITING']);
        $this->assertSame(1, $waiting['records']['pagination']['total']);
        $this->assertSame('50.000', $waiting['summary']['waiting']['planned_qty']);
    }

    public function test_search_is_literal_scoped_and_never_searches_hidden_supplier_or_receipt_fields(): void
    {
        $this->stock(['1']);
        $literal = $this->plan('PLAN_100', '10');
        $this->plan('PLANX100Y', '20');
        $this->receive($literal, '4', 'DELIVERY_100%');
        $foreign = Site::factory()->create(['name' => 'Sạp riêng không được xem']);
        $foreignPlan = PurchasePlan::factory()->create(['site_id' => $foreign->id, 'supplier_id' => $this->supplier->id, 'code' => 'PLAN_100-PRIVATE']);
        $this->actingAs($this->actor, 'web');
        foreach (['PLAN_100', 'DELIVERY_100%', 'Nhà cung cấp riêng 100%'] as $search) {
            $data = $this->data(['search' => $search]);
            $this->assertSame($search === 'Nhà cung cấp riêng 100%' ? 2 : 1, $data['records']['pagination']['total']);
            $this->assertFalse(collect($data['records']['data'])->contains('id', $foreignPlan->id));
        }
        $this->getJson('/crm/purchase-plans/data?site_id='.$foreign->id)->assertForbidden();
        $this->getJson('/crm/purchase-plans/sites?search=riêng')->assertOk()->assertJsonCount(0, 'data');
        $reader = $this->reader(['purchase-plans.view', 'suppliers.manage']);
        $this->actingAs($reader, 'web');
        $hidden = $this->data(['search' => 'PLAN_100']);
        $row = $hidden['records']['data'][0];
        $this->assertNull($row['supplier']);
        $this->assertNull($row['supplier_id']);
        $this->assertFalse($row['supplier_available']);
        $this->assertSame([], $row['delivery_refs']);
        $this->assertNull($row['received_at']);
        $this->assertSame('4.000', $row['received_qty']);
        $this->assertNull($row['receipt_count']);
        $this->assertFalse($hidden['summary']['confirmed']['available']);
        $this->assertNull($hidden['summary']['confirmed']['count']);
        foreach (['DELIVERY_100%', 'Nhà cung cấp riêng 100%'] as $search) {
            $this->assertSame(0, $this->data(['search' => $search])['records']['pagination']['total']);
        }
        $this->assertStringNotContainsString($this->supplier->name, json_encode($hidden, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        foreach (['status=RECEIVED', 'sort=code', 'supplier_id='.$this->supplier->id, 'page=0'] as $query) {
            $this->getJson('/crm/purchase-plans/data?'.$query)->assertUnprocessable();
        }
    }

    public function test_admission_intersects_office_and_domain_reads_and_planning_only_keeps_the_plan_projection(): void
    {
        $this->stock(['1']);
        $direct = $this->direct('DIRECT-PRIVATE', '5');
        foreach ([['purchase-plans.manage'], ['goods-receipts.view'], ['goods-receipts.create', 'identity.manage']] as $permissions) {
            $this->actingAs($this->reader($permissions), 'web');
            foreach (['', '/data', '/sites'] as $suffix) {
                $this->getJson('/crm/purchase-plans'.$suffix)->assertForbidden();
            }
            $this->getJson('/crm/purchase-plans/export?expected_source_fingerprint='.str_repeat('a', 64))->assertForbidden();
        }
        foreach ([['purchase-plans.view'], ['purchase-plans.manage', 'goods-receipts.view'],
            ['purchase-plans.manage', 'goods-receipts.create', 'identity.manage']] as $permissions) {
            $this->actingAs($this->reader($permissions), 'web');
            $this->get('/crm/purchase-plans')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Crm/PurchasePlans')->etc());
            $data = $this->data();
            $row = $data['records']['data'][0];
            $actualRead = in_array('goods-receipts.view', $permissions, true);
            $this->assertSame($actualRead ? 'DIRECT_RECEIPT' : 'PLAN', $row['kind']);
            $this->assertSame($actualRead ? $direct['document_id'] : $direct['plan_id'], $row['id']);
            $this->assertSame($actualRead, $data['summary']['confirmed']['available']);
            if (! $actualRead) {
                $serialized = json_encode($data, JSON_THROW_ON_ERROR);
                $this->assertStringNotContainsString($direct['document_id'], $serialized);
                $this->assertStringNotContainsString('DIRECT-PRIVATE', $serialized);
                $this->assertSame([], $row['delivery_refs']);
                $this->assertNull($row['receipt_count']);
                $this->assertNull($row['received_at']);
                $this->assertSame('5.000', $row['received_qty']);
            }
        }
        $staff = $this->reader(['purchase-plans.view']);
        $staff->roles()->attach(Role::query()->where('code', 'staff')->sole());
        $this->actingAs($staff, 'web')->getJson('/crm/purchase-plans/data')->assertForbidden();
        $unassigned = $this->reader(['purchase-plans.view'], [Site::factory()->create()]);
        $this->actingAs($unassigned, 'web');
        $this->assertSame(0, $this->data()['records']['pagination']['total']);
        $this->getJson('/crm/purchase-plans/data?site_id='.$this->site->id)->assertForbidden();
    }

    public function test_unproven_receipt_degrades_quantities_and_actual_kpis_instead_of_inventing_zero(): void
    {
        $this->stock(['1']);
        $plan = $this->plan('PROOF-PARTIAL', '100');
        $receipt = $this->receive($plan, '40', 'PROOF-DELIVERY');
        $this->actingAs($this->actor, 'web');
        $this->assertSame(1, $this->data()['summary']['confirmed']['count']);
        DB::table('stock_movements')->where('event_id', $receipt['stock_event_id'])->update(['qty_delta' => '39.000']);
        $bad = $this->data(['status' => 'SHORT']);
        $row = $bad['records']['data'][0];
        $this->assertSame('PARTIAL', $row['raw_status']);
        $this->assertSame('UNKNOWN', $row['display_status']);
        $this->assertSame('100.000', $row['planned_qty']);
        $this->assertFalse($row['quantities_available']);
        $this->assertNull($row['received_qty']);
        $this->assertNull($row['remaining_qty']);
        $this->assertSame('UNPROVEN_RECEIPT', $row['quantity_unavailable_reason']);
        $this->assertFalse($row['permissions']['receive']);
        $this->assertFalse($row['permissions']['close_short']);
        $this->assertFalse($bad['summary']['confirmed']['available']);
        $this->assertNull($bad['summary']['confirmed']['count']);
        $this->assertFalse($bad['summary']['shortages']['available']);
        $this->assertNull($bad['summary']['shortages']['remaining_qty']);
        DB::table('stock_movements')->where('event_id', $receipt['stock_event_id'])->update(['qty_delta' => '40.000', 'condition' => 'HOLD']);
        $this->assertFalse($this->data()['records']['data'][0]['quantities_available']);
        DB::table('stock_movements')->where('event_id', $receipt['stock_event_id'])->update(['condition' => 'SELLABLE']);
        DB::table('request_results')->where('result_reference', $receipt['document_id'])
            ->where('operation', 'purchasing.admin-plan-receipt.post')->update(['actor_user_id' => User::factory()->create()->id]);
        $this->assertFalse($this->data()['summary']['confirmed']['available']);
    }

    public function test_rows_line_quantities_and_summaries_use_one_snapshot_during_an_actual_receipt(): void
    {
        $this->stock(['1']);
        $plan = $this->plan('SNAPSHOT-PLAN', '100');
        $changed = false;
        DB::listen(function (QueryExecuted $event) use ($plan, &$changed): void {
            if (! $changed && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'select * from `purchase_plans`')) {
                $changed = true;
                $this->receive($plan, '40', 'SNAPSHOT-DELIVERY');
            }
        });
        $this->actingAs($this->actor, 'web');
        $before = $this->data();
        $this->assertTrue($changed);
        $this->assertSame('SENT', $before['records']['data'][0]['raw_status']);
        $this->assertSame('0.000', $before['records']['data'][0]['received_qty']);
        $this->assertSame('100.000', $before['records']['data'][0]['remaining_qty']);
        $this->assertSame(1, $before['summary']['waiting']['count']);
        $this->assertSame(0, $before['summary']['confirmed']['count']);
        $after = $this->data();
        $this->assertSame('PARTIAL', $after['records']['data'][0]['raw_status']);
        $this->assertSame('40.000', $after['records']['data'][0]['received_qty']);
        $this->assertSame('60.000', $after['records']['data'][0]['remaining_qty']);
        $this->assertSame(0, $after['summary']['waiting']['count']);
        $this->assertSame(1, $after['summary']['confirmed']['count']);
        $this->assertSame(1, $after['summary']['shortages']['count']);
        $this->assertNotSame($before['source_fingerprint'], $after['source_fingerprint']);
    }

    public function test_current_grant_revocation_during_snapshot_prevents_supplier_data_from_escaping(): void
    {
        $this->plan('REVOKE-PLAN', '10');
        $reader = $this->reader(['purchase-plans.view', 'suppliers.view']);
        $role = $reader->roles()->sole();
        $revoked = false;
        DB::listen(function (QueryExecuted $event) use ($role, &$revoked): void {
            if (! $revoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'select * from `purchase_plans`')) {
                $revoked = true;
                $role->permissions()->detach(Permission::query()->where('code', 'suppliers.view')->value('id'));
            }
        });
        $this->actingAs($reader, 'web');
        $response = $this->getJson('/crm/purchase-plans/data')->assertForbidden();
        $this->assertTrue($revoked);
        $this->assertStringNotContainsString($this->supplier->name, $response->getContent());
        $this->assertNull($this->data()['records']['data'][0]['supplier']);
        $reader->sites()->detach($this->site);
        $this->getJson('/crm/purchase-plans/data')->assertForbidden();
    }

    public function test_csv_matches_the_visible_page_and_filtered_summary_is_safe_readonly_and_rejects_stale_sources(): void
    {
        $fixture = $this->purchasingFixture();
        DB::table('sites')->where('id', $this->site->id)->update(['name' => '=HYPERLINK("https://example.invalid")']);
        DB::table('suppliers')->where('id', $this->supplier->id)->update(['name' => ' +SUM(1,2)']);
        $this->actingAs($this->actor, 'web');
        $data = $this->data(['page' => 2]);
        $query = [...$data['filters'], 'expected_source_fingerprint' => $data['source_fingerprint']];
        $before = $this->digests();
        $response = $this->get('/crm/purchase-plans/export?'.http_build_query($query))->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->assertHeader('X-Content-Type-Options', 'nosniff');
        $csv = $response->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString("' +SUM(1,2)", $csv);
        $this->assertStringContainsString($data['source_fingerprint'], $csv);
        $parsed = array_map(fn ($line) => str_getcsv($line, ',', '"', ''), explode("\r\n", substr($csv, 3)));
        $header = array_search('Loại nguồn', array_column($parsed, 0), true);
        $this->assertIsInt($header);
        $csvRows = array_values(array_filter(array_slice($parsed, $header + 1), fn ($row) => count($row) === 10));
        $this->assertSame(array_column($data['records']['data'], 'code'), array_column($csvRows, 1));
        $this->assertSame(3, count($csvRows));
        $kpi = collect($parsed)->first(fn ($row) => ($row[0] ?? null) === 'Lần thực nhập đã xác nhận');
        $this->assertSame('4', $kpi[1]);
        $this->assertSame($before, $this->digests());
        app(PurchasePlanCommands::class)->send($this->actor, $fixture['draft']->id, 'csv-source-changed',
            ['site_id' => $this->site->id, 'version' => $fixture['draft']->fresh()->version]);
        $this->getJson('/crm/purchase-plans/export?'.http_build_query($query))->assertConflict()->assertJsonPath('code', 'PURCHASING_SOURCE_CHANGED');
        $this->getJson('/crm/purchase-plans/export')->assertUnprocessable();
    }

    /** @return array<string,mixed> */
    private function purchasingFixture(): array
    {
        $this->stock(['1']);
        $partial = $this->plan('PLAN-PARTIAL', '100', '2026-12-02');
        $this->receive($partial, '40', 'DELIVERY-FIELD', true);
        $this->receive($partial, '30', 'DELIVERY-PLAN');
        $complete = $this->plan('PLAN-COMPLETE', '20');
        $this->receive($complete, '20', 'DELIVERY-COMPLETE');
        $direct = $this->direct('DELIVERY-DIRECT', '5');
        $this->plan('PLAN-WAITING', '50');
        $draft = $this->plan('PLAN-DRAFT', '10', '2026-12-03', false);
        $closed = $this->plan('PLAN-CLOSED', '25');
        app(PurchasePlanCommands::class)->closeShort($this->actor, $closed->id, 'fixture-close',
            ['site_id' => $this->site->id, 'version' => $closed->version, 'reason' => 'Nhà cung cấp không giao phần còn lại']);
        $cancelled = $this->plan('PLAN-CANCELLED', '12', '2026-12-03', false);
        app(PurchasePlanCommands::class)->cancel($this->actor, $cancelled->id, 'fixture-cancel',
            ['site_id' => $this->site->id, 'version' => $cancelled->version, 'reason' => 'Dừng đặt hàng']);

        return compact('partial', 'complete', 'direct', 'draft');
    }

    private function plan(string $code, string $qty, string $date = '2026-12-03', bool $send = true): PurchasePlan
    {
        $commands = app(PurchasePlanCommands::class);
        $saved = $commands->save($this->actor, 'save-'.$code, ['site_id' => $this->site->id, 'supplier_id' => $this->supplier->id,
            'code' => $code, 'expected_date' => $date, 'lines' => [['product_id' => $this->product->id, 'planned_qty' => $qty, 'expected_date' => $date]]]);
        if ($send) {
            $commands->send($this->actor, $saved['document_id'], 'send-'.$code, ['site_id' => $this->site->id, 'version' => $saved['version']]);
        }

        return PurchasePlan::query()->findOrFail($saved['document_id']);
    }

    /** @return array<string,mixed> */
    private function receive(PurchasePlan $plan, string $qty, string $delivery, bool $field = false): array
    {
        $plan->refresh();
        $input = ['site_id' => $this->site->id, 'version' => $plan->version, 'delivery_ref' => $delivery,
            'lines' => [['purchase_plan_line_id' => $plan->lines()->sole()->id, 'accepted_qty' => $qty, 'condition' => 'SELLABLE']]];

        return $field
            ? app(ReceiveGoods::class)->handle($this->actor, $plan->id, 'receive-'.$delivery, [...$input, 'expected_shift_id' => $this->shift])
            : app(PostAdminDirectReceipt::class)->receivePlan($this->actor, $plan->id, 'receive-'.$delivery, $input);
    }

    /** @return array<string,mixed> */
    private function direct(string $delivery, string $qty): array
    {
        return app(PostAdminDirectReceipt::class)->handle($this->actor, 'direct-'.$delivery,
            ['site_id' => $this->site->id, 'supplier_id' => $this->supplier->id, 'delivery_ref' => $delivery,
                'lines' => [['product_id' => $this->product->id, 'accepted_qty' => $qty]]]);
    }

    /** @param list<string> $permissions
     * @param  list<Site>|null  $sites
     */
    private function reader(array $permissions, ?array $sites = null): User
    {
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->whereIn('code', $permissions)->pluck('id'));
        $reader = User::factory()->create();
        $reader->roles()->attach($role);
        $reader->sites()->attach(array_map(fn (Site $site) => $site->id, $sites ?? [$this->site]));

        return $reader;
    }

    /** @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    private function data(array $filters = []): array
    {
        return $this->getJson('/crm/purchase-plans/data?'.http_build_query($filters))->assertOk()->json();
    }

    /** @return array<string,string> */
    private function digests(): array
    {
        $tables = TestSchemaLifecycle::tableListing(DB::connection());
        sort($tables, SORT_STRING);
        $digests = [];
        foreach ($tables as $table) {
            $rows = DB::table($table)->get()->map(function ($record): string {
                $row = (array) $record;
                ksort($row, SORT_STRING);

                return json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            })->sort()->values()->all();
            $digests[$table] = hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
        }

        return $digests;
    }
}
